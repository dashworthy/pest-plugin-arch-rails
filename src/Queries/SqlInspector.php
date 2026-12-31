<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Queries;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Excerpt;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use Illuminate\Database\Query\Expression;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;

final readonly class SqlInspector implements LocatingInspector
{
    private const string EXPRESSION = Expression::class;

    /**
     * @var list<string>
     */
    private const array SQL_TAKING_METHODS = [
        'crossjoinsub',
        'fromraw',
        'fromsub',
        'groupbyraw',
        'havingraw',
        'joinlateral',
        'joinsub',
        'leftjoinlateral',
        'leftjoinsub',
        'orderbyraw',
        'orhavingraw',
        'orwhereraw',
        'rightjoinsub',
        'selectraw',
        'selectsub',
        'unionall',
        'whereraw',
    ];

    /**
     * @var list<string>
     */
    private const array BUILDER_ONLY_JOIN_METHODS = ['joinwhere', 'leftjoin', 'leftjoinwhere', 'rightjoin', 'rightjoinwhere'];

    /**
     * @var list<string>
     */
    private const array COLLECTION_CALLS = ['all', 'collect', 'toarray', 'values', 'keys'];

    /**
     * @param  list<class-string>  $allowedIn
     */
    public function __construct(private array $allowedIn = []) {}

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;

        if (array_any($this->allowedIn, fn (string $allowed): bool => is_a($class->getName(), $allowed, true))) {
            return [];
        }

        $findings = [];

        foreach (ClassMember::of($class) as $member) {
            foreach ($member->leftmostViolationPerLine(fn (Node $node): ?string => $this->describe($node, $class)) as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf('Expecting %s to write no SQL, but %s %s on line %d. %s', $class->getName(), $member->describedIn($class), $what, $line, $this->advice()),
                    $member->file,
                    $line,
                );
            }
        }

        return $findings;
    }

    private function advice(): string
    {
        $instead = 'Read the data through Eloquent models, relationships and the query builder\'s own methods instead';

        return match (count($this->allowedIn)) {
            0 => $instead.', or move the SQL into a migration.',
            1 => sprintf('%s, or move the SQL into %s or a class that extends it.', $instead, $this->allowedIn[0]),
            default => sprintf('%s, or move the SQL into one of %s, or a class that extends one.', $instead, implode(', ', $this->allowedIn)),
        };
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function describe(Node $node, ReflectionClass $class): ?string
    {
        return match (true) {
            $node instanceof MethodCall, $node instanceof NullsafeMethodCall => $this->methodCall($node),
            $node instanceof StaticCall => $this->staticCall($node, $class),
            $node instanceof New_ => $this->construction($node, $class),
            $node instanceof String_ => $this->text($node->value, $node->value),
            $node instanceof InterpolatedString => $this->text($this->joinParts($node, '?'), $this->joinParts($node, '{...}')),
            default => null,
        };
    }

    private function methodCall(MethodCall|NullsafeMethodCall $call): ?string
    {
        if (! $call->name instanceof Identifier) {
            return null;
        }

        $name = $call->name->toLowerString();
        $arguments = $this->arguments($call->args);

        $writes = in_array($name, self::SQL_TAKING_METHODS, true)
            || $name === 'raw'
            || in_array($name, self::BUILDER_ONLY_JOIN_METHODS, true)
            || ($arguments !== null && $name === 'join' && $this->isQueryJoin($arguments))
            || ($arguments !== null && $name === 'crossjoin' && $this->isQueryCrossJoin($arguments))
            || ($arguments !== null && $name === 'union' && $this->isQueryUnion($call->var, $arguments));

        return $writes ? sprintf('calls ->%s()', $call->name->toString()) : null;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function staticCall(StaticCall $call, ReflectionClass $class): ?string
    {
        if (! $call->name instanceof Identifier) {
            return null;
        }

        $target = ClassNames::resolve($call->class, $class);

        if ($target === null) {
            return null;
        }

        $name = $call->name->toLowerString();
        $described = sprintf('calls %s::%s()', $call->class instanceof Name ? $call->class->getLast() : $target, $call->name->toString());

        if (ClassNames::isDatabaseFacade($target)) {
            return in_array($name, ClassNames::NON_QUERYING_DB_METHODS, true) ? null : $described;
        }

        if (in_array($name, self::SQL_TAKING_METHODS, true)) {
            return $described;
        }

        $joins = ['raw', 'join', 'crossjoin', 'union', ...self::BUILDER_ONLY_JOIN_METHODS];

        return in_array($name, $joins, true) && ClassNames::isModel($target) ? $described : null;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function construction(New_ $new, ReflectionClass $class): ?string
    {
        $target = ClassNames::resolve($new->class, $class);

        return $target !== null && strcasecmp($target, self::EXPRESSION) === 0
            ? 'builds a raw new Expression()'
            : null;
    }

    private function joinParts(InterpolatedString $string, string $placeholder): string
    {
        return implode('', array_map(
            fn (Node $part): string => $part instanceof InterpolatedStringPart ? $part->value : $placeholder,
            $string->parts,
        ));
    }

    private function text(string $value, string $shown): ?string
    {
        if (! SqlText::contains($value)) {
            return null;
        }

        return sprintf("writes the SQL '%s'", Excerpt::of(trim($shown)));
    }

    /**
     * @param  array<Node>  $args
     * @return list<Expr>|null
     */
    private function arguments(array $args): ?array
    {
        $arguments = [];

        foreach ($args as $arg) {
            if (! $arg instanceof Arg || $arg->unpack) {
                return null;
            }

            $arguments[] = $arg->value;
        }

        return $arguments;
    }

    /**
     * A query join names a table and then a column, a closure, or an operator and a second column. A collection's
     * join() takes at most a glue and a final glue.
     *
     * @param  list<Expr>  $arguments
     */
    private function isQueryJoin(array $arguments): bool
    {
        if (count($arguments) >= 3) {
            return true;
        }

        if (count($arguments) !== 2) {
            return false;
        }

        if ($this->isCallable($arguments[1])) {
            return true;
        }

        return $arguments[0] instanceof String_ && preg_match('/^\w+(?:\s+as\s+\w+)?$/i', $arguments[0]->value) === 1
            && $arguments[1] instanceof String_ && preg_match('/^\w+\.\w+$/', $arguments[1]->value) === 1;
    }

    /**
     * A query cross join names a table; a collection's cross join takes arrays.
     *
     * @param  list<Expr>  $arguments
     */
    private function isQueryCrossJoin(array $arguments): bool
    {
        return $arguments !== [] && ($arguments[0] instanceof String_ || $arguments[0] instanceof InterpolatedString || $arguments[0] instanceof Concat);
    }

    /**
     * A query union takes a builder or a closure; a collection's takes an array or another collection.
     *
     * @param  list<Expr>  $arguments
     */
    private function isQueryUnion(Expr $receiver, array $arguments): bool
    {
        if ($arguments === [] || $this->isCollectionCall($receiver)) {
            return false;
        }

        $argument = $arguments[0];

        if ($this->isCallable($argument)) {
            return true;
        }

        return ! $argument instanceof Array_ && ! $this->isCollectionCall($argument);
    }

    private function isCollectionCall(Expr $expression): bool
    {
        $name = match (true) {
            $expression instanceof FuncCall && $expression->name instanceof Name => $expression->name->toLowerString(),
            ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall) && $expression->name instanceof Identifier => $expression->name->toLowerString(),
            default => null,
        };

        return in_array($name, self::COLLECTION_CALLS, true);
    }

    private function isCallable(Expr $expression): bool
    {
        return $expression instanceof Closure || $expression instanceof ArrowFunction;
    }
}
