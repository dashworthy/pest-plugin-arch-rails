<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Case_;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;

final readonly class ResourceWordingInspector implements LocatingInspector
{
    private const string STR = Str::class;

    private const string NUMBER = Number::class;

    /** @var list<string> */
    private const array WORDING_FUNCTIONS = ['__', 'lcfirst', 'number_format', 'sprintf', 'trans', 'trans_choice', 'ucfirst', 'ucwords', 'vsprintf'];

    /** @var list<string> */
    private const array GLUE_FUNCTIONS = ['implode', 'join'];

    /** @var list<string> */
    private const array STR_METHODS = ['apa', 'headline', 'lcfirst', 'of', 'plural', 'pluralstudly', 'singular', 'title', 'ucfirst'];

    /** @var list<string> */
    private const array FORMAT_METHODS = ['diffforhumans', 'format', 'isoformat', 'todaydatetimestring', 'toformatteddatestring', 'toformatteddaydatestring', 'translatedformat'];

    /** @var list<string> */
    private const array LABEL_METHODS = ['label', 'tone'];

    private const int QUOTED = 60;

    public function __construct(private bool $allowEnumLabels = true) {}

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;
        $findings = [];

        foreach (ClassMember::of($class) as $member) {
            $violations = $member->violations(fn (Node $node, array $ancestors): ?string => $this->describe($node, $ancestors, $class));

            foreach ($violations as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf(
                        'Expecting %s to word nothing, but %s %s on line %d. Return the raw value, such as a name, a count, an enum value or an ISO 8601 time, and let the frontend write the words instead.',
                        $class->getName(),
                        $member->describedIn($class),
                        $what,
                        $line,
                    ),
                    $member->file,
                    $line,
                );
            }
        }

        return $findings;
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     */
    private function describe(Node $node, array $ancestors, ReflectionClass $class): ?string
    {
        $what = match (true) {
            $node instanceof Concat, $node instanceof AssignOp\Concat => $this->hasWords($this->pieces($node)) ? 'joins words with .' : null,
            $node instanceof InterpolatedString => $this->hasWords($this->pieces($node)) ? sprintf('interpolates "%s"', $this->quote(implode('', array_map(
                fn (Node $part): string => $part instanceof InterpolatedStringPart ? $part->value : '{...}',
                $node->parts,
            )))) : null,
            $node instanceof String_ => $this->hasWords([$node->value]) ? sprintf("writes the words '%s'", $this->quote($node->value)) : null,
            $this->isWordingCall($node, $class) => sprintf('calls %s', $this->callName($node)),
            default => null,
        };

        if ($what === null || $this->isNotOutput($node, $ancestors)) {
            return null;
        }

        return ! $node instanceof Expr || $this->isWordingCall($node, $class) || ! $this->isPassedToQuietCall($ancestors, $class) ? $what : null;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function isWordingCall(Node $node, ReflectionClass $class): bool
    {
        if ($node instanceof FuncCall && $node->name instanceof Name) {
            $name = $node->name->toLowerString();

            return in_array($name, self::WORDING_FUNCTIONS, true)
                || (in_array($name, self::GLUE_FUNCTIONS, true) && $this->firstArgument($node) instanceof String_);
        }

        if ($node instanceof StaticCall && $node->name instanceof Identifier) {
            $target = strtolower(ClassNames::resolve($node->class, $class) ?? '');

            return ($target === strtolower(self::NUMBER) || $target === 'number')
                || (in_array($target, [strtolower(self::STR), 'str'], true) && in_array($node->name->toLowerString(), self::STR_METHODS, true));
        }

        if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->name instanceof Identifier) {
            $name = $node->name->toLowerString();
            $glue = $this->firstArgument($node);

            return in_array($name, self::FORMAT_METHODS, true)
                || (in_array($name, self::GLUE_FUNCTIONS, true) && $glue instanceof String_ && preg_match('/\s/', $glue->value) === 1)
                || (! $this->allowEnumLabels && in_array($name, self::LABEL_METHODS, true));
        }

        return false;
    }

    /**
     * @param  list<string>  $pieces
     */
    private function hasWords(array $pieces): bool
    {
        return array_any($pieces, fn (string $piece): bool => preg_match('/\s|\p{Lu}/u', $piece) === 1);
    }

    /**
     * @return list<string>
     */
    private function pieces(Node $node): array
    {
        return match (true) {
            $node instanceof String_ => [$node->value],
            $node instanceof InterpolatedStringPart => [$node->value],
            $node instanceof InterpolatedString => array_merge(...array_map($this->pieces(...), $node->parts)),
            $node instanceof Concat => [...$this->pieces($node->left), ...$this->pieces($node->right)],
            $node instanceof AssignOp\Concat => $this->pieces($node->expr),
            default => [],
        };
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     */
    private function isPassedToQuietCall(array $ancestors, ReflectionClass $class): bool
    {
        $upward = array_reverse($ancestors);

        foreach ($upward as $index => $ancestor) {
            if ($ancestor instanceof ArrayItem || $ancestor instanceof Array_ || $ancestor instanceof Concat
                || $ancestor instanceof InterpolatedString || $ancestor instanceof Ternary || $ancestor instanceof Coalesce) {
                continue;
            }

            return $ancestor instanceof Arg && $this->isQuietCall($upward[$index + 1] ?? null, $class);
        }

        return false;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function isQuietCall(?Node $call, ReflectionClass $class): bool
    {
        return ($call instanceof FuncCall || $call instanceof MethodCall || $call instanceof NullsafeMethodCall
            || $call instanceof StaticCall || $call instanceof New_) && ! $this->isWordingCall($call, $class);
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function isNotOutput(Node $node, array $ancestors): bool
    {
        $chain = [...$ancestors, $node];

        for ($index = count($chain) - 2; $index >= 0; $index--) {
            $parent = $chain[$index];
            $child = $chain[$index + 1];

            $quiet = match (true) {
                $parent instanceof ArrayItem => $parent->key === $child,
                $parent instanceof ArrayDimFetch => $parent->dim === $child,
                $parent instanceof MatchArm => in_array($child, $parent->conds ?? [], true),
                $parent instanceof Case_ => $parent->cond === $child,
                $parent instanceof BinaryOp\Identical, $parent instanceof BinaryOp\NotIdentical,
                $parent instanceof BinaryOp\Equal, $parent instanceof BinaryOp\NotEqual => true,
                $parent instanceof Attribute, $parent instanceof Throw_ => true,
                default => false,
            };

            if ($quiet) {
                return true;
            }
        }

        return false;
    }

    private function firstArgument(FuncCall|MethodCall|NullsafeMethodCall $call): ?Expr
    {
        $first = $call->args[0] ?? null;

        return $first instanceof Arg ? $first->value : null;
    }

    private function callName(Node $call): string
    {
        return match (true) {
            $call instanceof FuncCall && $call->name instanceof Name => $call->name->toString().'()',
            $call instanceof StaticCall && $call->name instanceof Identifier => sprintf('%s::%s()', $call->class instanceof Name ? $call->class->getLast() : 'static', $call->name->toString()),
            ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->name instanceof Identifier => '->'.$call->name->toString().'()',
            default => 'a wording function',
        };
    }

    private function quote(string $value): string
    {
        $flat = (string) preg_replace('/\s+/', ' ', $value);

        return mb_strlen($flat) > self::QUOTED ? mb_substr($flat, 0, self::QUOTED).'...' : $flat;
    }
}
