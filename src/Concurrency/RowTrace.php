<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Concurrency;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Excerpt;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Throwable;

final readonly class RowTrace
{
    public const int MODEL = 0;

    public const int RELATION = 1;

    private const int ROWS = 2;

    private const int MAX_DEPTH = 8;

    /**
     * @var list<string>
     */
    private const array LOCKS = ['lockforupdate', 'sharedlock'];

    /**
     * @var list<string>
     */
    private const array CREATIONS = [
        'create',
        'createorfirst',
        'createquietly',
        'firstorcreate',
        'forcecreate',
        'forcecreatequietly',
        'make',
        'newinstance',
        'replicate',
        'replicatequietly',
        'updateorcreate',
    ];

    /**
     * @var list<string>
     */
    private const array READ_PREFIXES = ['find', 'first'];

    /**
     * @var list<string>
     */
    private const array READS = [
        'all',
        'cursor',
        'cursorpaginate',
        'fresh',
        'get',
        'lazy',
        'lazybyid',
        'lazybyiddesc',
        'paginate',
        'simplepaginate',
        'sole',
    ];

    /**
     * @var list<string>
     */
    private const array SAME_ROW_METHODS = [
        'fill',
        'forcefill',
        'load',
        'loadcount',
        'loadmissing',
        'makehidden',
        'makevisible',
        'refresh',
        'setattribute',
        'setrawattributes',
        'setrelation',
        'setrelations',
        'syncoriginal',
        'unsetrelation',
        'unsetrelations',
    ];

    /**
     * @var list<string>
     */
    private const array HIGHER_ORDER_PROXIES = ['each', 'every', 'filter', 'first', 'flatmap', 'keyby', 'last', 'map', 'reject', 'sortby', 'sortbydesc', 'unique'];

    /**
     * @var list<string>
     */
    private const array PASS_THROUGH_FUNCTIONS = ['collect', 'tap'];

    /**
     * @param  ReflectionClass<object>  $class
     * @param  array<string, ClassMethod>  $methods
     * @param  array<string, true>  $traitMethods
     * @param  array<string, list<array{MethodCall|NullsafeMethodCall|StaticCall, list<Node>}>>  $callSites
     */
    private function __construct(
        private ReflectionClass $class,
        private array $methods,
        private array $traitMethods,
        private array $callSites,
    ) {}

    /**
     * @param  ReflectionClass<object>  $class
     * @param  list<ClassMember>  $members
     */
    public static function of(ReflectionClass $class, array $members): self
    {
        $methods = [];
        $traitMethods = [];
        $callSites = [];

        foreach ($members as $member) {
            if (! $member->node instanceof ClassMethod) {
                continue;
            }

            $method = $member->node->name->toLowerString();

            if (! isset($methods[$method]) && strcasecmp($member->declaringClass, $class->getName()) !== 0) {
                $traitMethods[$method] = true;
            }

            $methods[$method] ??= $member->node;

            self::walk($member->node, function (Node $node, array $ancestors) use ($class, &$callSites): void {
                $name = self::ownCallName($node, $class);

                if ($name !== null && ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)) {
                    $callSites[$name][] = [$node, $ancestors];
                }
            });
        }

        return new self($class, $methods, $traitMethods, $callSites);
    }

    /**
     * @param  list<Node>  $ancestors
     */
    public function receiver(Expr $receiver, array $ancestors, int $position, int $mode): RowVerdict
    {
        return $this->classify($receiver, $ancestors, $position, $mode, 0, true);
    }

    public function text(Expr $expression): string
    {
        return match (true) {
            $expression instanceof Variable => is_string($expression->name) ? '$'.$expression->name : '$(a variable)',
            $expression instanceof PropertyFetch => $this->text($expression->var).'->'.$this->nameOf($expression->name),
            $expression instanceof NullsafePropertyFetch => $this->text($expression->var).'?->'.$this->nameOf($expression->name),
            $expression instanceof MethodCall => $this->text($expression->var).'->'.$this->nameOf($expression->name).$this->argumentsText($expression),
            $expression instanceof NullsafeMethodCall => $this->text($expression->var).'?->'.$this->nameOf($expression->name).$this->argumentsText($expression),
            $expression instanceof StaticCall => ($expression->class instanceof Name ? $expression->class->getLast() : $this->text($expression->class)).'::'.$this->nameOf($expression->name).$this->argumentsText($expression),
            $expression instanceof ArrayDimFetch => $this->text($expression->var).'['.($expression->dim instanceof Expr ? Excerpt::of((new Standard)->prettyPrintExpr($expression->dim)) : '').']',
            default => Excerpt::of((new Standard)->prettyPrintExpr($expression)),
        };
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function classify(Expr $expression, array $ancestors, int $position, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        if ($depth > self::MAX_DEPTH) {
            return RowVerdict::skipped();
        }

        $next = $depth + 1;

        return match (true) {
            $expression instanceof MethodCall, $expression instanceof NullsafeMethodCall, $expression instanceof StaticCall => $this->chain($expression, $ancestors, $position, $mode, $next, $followParameters),
            $expression instanceof Variable => $this->variable($expression, $ancestors, $position, $mode, $next, $followParameters),
            $expression instanceof PropertyFetch, $expression instanceof NullsafePropertyFetch => $this->property($expression, $ancestors, $position, $mode, $next, $followParameters),
            $expression instanceof ArrayDimFetch => $this->classify($expression->var, $ancestors, $position, self::ROWS, $next, $followParameters),
            $expression instanceof New_ => RowVerdict::passes(),
            $expression instanceof Assign, $expression instanceof AssignRef => $this->classify($expression->expr, $ancestors, $position, $mode, $next, $followParameters),
            $expression instanceof Ternary => RowVerdict::worst([
                $this->classify($expression->if ?? $expression->cond, $ancestors, $position, $mode, $next, $followParameters),
                $this->classify($expression->else, $ancestors, $position, $mode, $next, $followParameters),
            ]),
            $expression instanceof Coalesce => RowVerdict::worst([
                $this->classify($expression->left, $ancestors, $position, $mode, $next, $followParameters),
                $this->classify($expression->right, $ancestors, $position, $mode, $next, $followParameters),
            ]),
            $expression instanceof Match_ => RowVerdict::worst(array_values(array_map(
                fn (Node\MatchArm $arm): RowVerdict => $this->classify($arm->body, $ancestors, $position, $mode, $next, $followParameters),
                $expression->arms,
            ))),
            $expression instanceof FuncCall => $this->functionCall($expression, $ancestors, $position, $mode, $next, $followParameters),
            default => RowVerdict::skipped(),
        };
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function chain(MethodCall|NullsafeMethodCall|StaticCall $outermost, array $ancestors, int $position, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        $calls = [];
        $base = $outermost;

        while ($base instanceof MethodCall || $base instanceof NullsafeMethodCall || $base instanceof StaticCall) {
            $calls[] = $base;

            if ($base instanceof StaticCall) {
                break;
            }

            $base = $base->var;
        }

        if (array_any($calls, fn (Expr $call): bool => in_array($this->callName($call), self::LOCKS, true))) {
            return RowVerdict::passes();
        }

        $throughQuery = false;
        $read = null;

        foreach ($calls as $call) {
            $name = $this->callName($call);

            if (in_array($name, self::CREATIONS, true)) {
                return RowVerdict::passes();
            }

            if (self::ownCallName($call, $this->class) !== null) {
                $helper = $this->helper((string) $name, $mode, $depth);

                return $read === null || ! $helper->fails() ? $helper : $this->read($read);
            }

            if ($name !== null && $this->isRead($name)) {
                $read = $call;

                continue;
            }

            if (! in_array($name, self::SAME_ROW_METHODS, true)) {
                $throughQuery = true;
            }
        }

        if ($read !== null) {
            return $read === $calls[count($calls) - 1] && ($base instanceof Variable || $base instanceof ArrayDimFetch)
                ? $this->classify($base, $ancestors, $position, self::ROWS, $depth, $followParameters)
                : $this->read($read);
        }

        if ($base instanceof StaticCall || $this->isThis($base) || ($throughQuery && $mode === self::MODEL)) {
            return RowVerdict::skipped();
        }

        return $this->classify($base, $ancestors, $position, $mode === self::RELATION ? self::MODEL : $mode, $depth, $followParameters);
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function variable(Variable $variable, array $ancestors, int $position, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        if (! is_string($variable->name) || $variable->name === 'this') {
            return RowVerdict::skipped();
        }

        $index = $this->scopeIndex($ancestors);

        if ($index === null) {
            return RowVerdict::skipped();
        }

        $scope = $ancestors[$index];
        assert($scope instanceof FunctionLike);
        $scopeAncestors = array_slice($ancestors, 0, $index + 1);
        $assignment = $this->latestAssignment($scope, $variable->name, $position);

        if ($assignment !== null) {
            [$source, $at, $sourceMode] = $assignment;

            return $this->classify($source, $scopeAncestors, $at, $sourceMode ?? $mode, $depth, $followParameters)->hop();
        }

        $parameter = array_find($scope->getParams(), fn (Param $param): bool => $param->var instanceof Variable && $param->var->name === $variable->name);
        $outer = array_slice($ancestors, 0, $index);

        if ($parameter instanceof Param) {
            return $this->parameter($parameter, $scope, $outer, $mode, $depth, $followParameters);
        }

        if ($scope instanceof ArrowFunction || ($scope instanceof Closure && array_any($scope->uses, fn (Expr\ClosureUse $use): bool => $use->var->name === $variable->name))) {
            return $this->classify($variable, $outer, $scope->getStartFilePos(), $mode, $depth, $followParameters);
        }

        return RowVerdict::incoming('$'.$variable->name, null, $mode === self::ROWS, 'assigned nowhere before it');
    }

    /**
     * @param  list<Node>  $outer
     */
    private function parameter(Param $parameter, FunctionLike $scope, array $outer, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        assert($parameter->var instanceof Variable && is_string($parameter->var->name));
        $name = '$'.$parameter->var->name;

        if (! $scope instanceof ClassMethod) {
            return $this->closureParameter($name, $scope, $outer, $mode, $depth, $followParameters);
        }

        if ($mode !== self::ROWS && $this->typedAsNoModel($parameter->type)) {
            return RowVerdict::skipped();
        }

        $failure = RowVerdict::incoming($name, null, $mode === self::ROWS, sprintf('a parameter of %s()', $scope->name->toString()));

        if ($scope->isPublic()) {
            return $failure;
        }

        if (! $followParameters) {
            return RowVerdict::skipped();
        }

        $method = $scope->name->toLowerString();
        $sites = $this->callSites[$method] ?? [];

        if ($sites === []) {
            return $scope->isPrivate() || isset($this->traitMethods[$method]) ? RowVerdict::skipped() : $failure;
        }

        $position = array_search($parameter, $scope->getParams(), true);
        $verdicts = [];

        foreach ($sites as [$call, $callAncestors]) {
            $argument = $this->argument($call, (int) $position, $parameter->var->name);

            $verdicts[] = $argument instanceof Expr
                ? $this->classify($argument, $callAncestors, $call->getStartFilePos(), $mode, $depth, true)->passedAs($this->text($argument), $call->getStartLine())
                : ($call->isFirstClassCallable() ? $failure : RowVerdict::skipped());
        }

        return RowVerdict::worst($verdicts);
    }

    /**
     * @param  list<Node>  $outer
     */
    private function closureParameter(string $name, FunctionLike $closure, array $outer, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        $argument = $outer[count($outer) - 1] ?? null;
        $call = $outer[count($outer) - 2] ?? null;
        $failure = RowVerdict::incoming($name, null, $mode === self::ROWS, 'a parameter of a closure');

        if (! $argument instanceof Arg) {
            return $failure;
        }

        $callAncestors = array_slice($outer, 0, -2);

        if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
            return $this->classify($call->var, $callAncestors, $closure->getStartFilePos(), self::ROWS, $depth, $followParameters)->hop();
        }

        if ($call instanceof FuncCall && $call->name instanceof Name && $call->name->toLowerString() === 'tap' && ($call->args[1] ?? null) === $argument && ($call->args[0] ?? null) instanceof Arg) {
            return $this->classify($call->args[0]->value, $callAncestors, $closure->getStartFilePos(), $mode, $depth, $followParameters)->hop();
        }

        return $failure;
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function property(PropertyFetch|NullsafePropertyFetch $fetch, array $ancestors, int $position, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        $root = $fetch->var;

        while ($root instanceof PropertyFetch || $root instanceof NullsafePropertyFetch) {
            $root = $root->var;
        }

        if ($this->isThis($root)) {
            return RowVerdict::skipped();
        }

        if ($mode === self::MODEL && $fetch->name instanceof Identifier && in_array($fetch->name->toLowerString(), self::HIGHER_ORDER_PROXIES, true)) {
            return $this->classify($fetch->var, $ancestors, $position, self::ROWS, $depth, $followParameters);
        }

        if ($mode !== self::ROWS && $this->propertyTypedAsNoModel($fetch, $ancestors)) {
            return RowVerdict::skipped();
        }

        return RowVerdict::incoming($this->text($fetch), $fetch->getStartLine(), $mode === self::ROWS);
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function functionCall(FuncCall $call, array $ancestors, int $position, int $mode, int $depth, bool $followParameters): RowVerdict
    {
        $first = $call->args[0] ?? null;

        if (! $call->name instanceof Name || ! in_array($call->name->toLowerString(), self::PASS_THROUGH_FUNCTIONS, true) || ! $first instanceof Arg) {
            return RowVerdict::skipped();
        }

        return $this->classify($first->value, $ancestors, $position, $mode, $depth, $followParameters);
    }

    private function read(MethodCall|NullsafeMethodCall|StaticCall $call): RowVerdict
    {
        $copyOf = $this->callName($call) === 'fresh' && ! $call instanceof StaticCall ? $this->text($call->var) : '';

        return RowVerdict::read($this->nameOf($call->name), $call->name->getStartLine(), $copyOf);
    }

    private function helper(string $name, int $mode, int $depth): RowVerdict
    {
        $method = $this->methods[$name] ?? null;

        if (! $method instanceof ClassMethod) {
            return RowVerdict::skipped();
        }

        $verdicts = [];

        foreach (self::ownNodes($method, Return_::class) as $return) {
            $verdicts[] = $return->expr instanceof Expr
                ? $this->classify($return->expr, [$method], $return->getStartFilePos(), $mode, $depth, false)
                : RowVerdict::skipped();
        }

        return RowVerdict::worst($verdicts);
    }

    /**
     * @return array{Expr, int, ?int}|null
     */
    private function latestAssignment(FunctionLike $scope, string $name, int $position): ?array
    {
        $latest = null;
        $latestEnd = -1;

        foreach (self::ownNodes($scope, Node::class) as $node) {
            $found = match (true) {
                ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignCoalesce) && $node->var instanceof Variable => $node->var->name === $name ? [$node->expr, $node->getStartFilePos(), null, $node->getEndFilePos()] : null,
                $node instanceof Assign && ($node->var instanceof Expr\List_ || $node->var instanceof Expr\Array_) => $this->binds($node->var, $name) ? [$node->expr, $node->getStartFilePos(), self::ROWS, $node->getEndFilePos()] : null,
                $node instanceof Foreach_ => $this->binds($node->valueVar, $name) ? [$node->expr, $node->getStartFilePos(), self::ROWS, $node->valueVar->getEndFilePos()] : null,
                default => null,
            };

            if ($found !== null && $found[3] < $position && $found[3] > $latestEnd) {
                $latest = [$found[0], $found[1], $found[2]];
                $latestEnd = $found[3];
            }
        }

        return $latest;
    }

    private function binds(Expr $target, string $name): bool
    {
        return (new NodeFinder)->findFirst($target, fn (Node $node): bool => $node instanceof Variable && $node->name === $name) instanceof Node;
    }

    private function argument(MethodCall|NullsafeMethodCall|StaticCall $call, int $position, string $name): ?Expr
    {
        if ($call->isFirstClassCallable()) {
            return null;
        }

        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->unpack) {
                return null;
            }

            if ($argument->name instanceof Identifier ? $argument->name->toString() === $name : $index === $position) {
                return $argument->value;
            }
        }

        return null;
    }

    private function isRead(string $name): bool
    {
        return in_array($name, self::READS, true)
            || array_any(self::READ_PREFIXES, fn (string $prefix): bool => str_starts_with($name, $prefix));
    }

    private function isThis(Node $node): bool
    {
        return $node instanceof Variable && $node->name === 'this';
    }

    private function callName(Expr $call): ?string
    {
        return ($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall) && $call->name instanceof Identifier
            ? $call->name->toLowerString()
            : null;
    }

    private function nameOf(Node $name): string
    {
        return $name instanceof Identifier ? $name->toString() : '{...}';
    }

    private function argumentsText(MethodCall|NullsafeMethodCall|StaticCall $call): string
    {
        return $call->args === [] ? '()' : '(...)';
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function scopeIndex(array $ancestors): ?int
    {
        for ($index = count($ancestors) - 1; $index >= 0; $index--) {
            if ($ancestors[$index] instanceof ClassMethod || $ancestors[$index] instanceof Closure || $ancestors[$index] instanceof ArrowFunction || $ancestors[$index] instanceof Function_) {
                return $index;
            }
        }

        return null;
    }

    private function typedAsNoModel(?Node $type): bool
    {
        if (! $type instanceof Node) {
            return false;
        }

        $names = array_map(fn (Name $name): string => $name->toString(), (new NodeFinder)->findInstanceOf([$type], Name::class));

        return ! array_any($names, ClassNames::isModel(...));
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function propertyTypedAsNoModel(PropertyFetch|NullsafePropertyFetch $fetch, array $ancestors): bool
    {
        $index = $this->scopeIndex($ancestors);

        if (! $fetch->var instanceof Variable || ! $fetch->name instanceof Identifier || $index === null) {
            return false;
        }

        $scope = $ancestors[$index];
        assert($scope instanceof FunctionLike);
        $holder = $fetch->var->name;
        $parameter = array_find($scope->getParams(), fn (Param $param): bool => $param->var instanceof Variable && $param->var->name === $holder);

        if (! $parameter instanceof Param || ! $parameter->type instanceof Name) {
            return false;
        }

        try {
            $holderClass = $parameter->type->toString();
            $property = class_exists($holderClass) && property_exists($holderClass, $fetch->name->toString())
                ? new ReflectionClass($holderClass)->getProperty($fetch->name->toString())->getType()
                : null;
        } catch (Throwable) {
            return false;
        }

        $types = $property instanceof ReflectionUnionType ? $property->getTypes() : [$property];
        $named = array_filter($types, fn (mixed $type): bool => $type instanceof ReflectionNamedType && ! in_array($type->getName(), ['mixed', 'object'], true));

        return $property instanceof ReflectionType
            && count($named) === count($types)
            && ! array_any($named, fn (ReflectionNamedType $type): bool => ClassNames::isModel($type->getName()));
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private static function ownCallName(Node $node, ReflectionClass $class): ?string
    {
        if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->var instanceof Variable && $node->var->name === 'this' && $node->name instanceof Identifier) {
            return $node->name->toLowerString();
        }

        if (! $node instanceof StaticCall || ! $node->name instanceof Identifier || ! $node->class instanceof Name) {
            return null;
        }

        $target = ClassNames::resolve($node->class, $class);

        return $target !== null && strcasecmp($target, $class->getName()) === 0 ? $node->name->toLowerString() : null;
    }

    /**
     * @template T of Node
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    private static function ownNodes(FunctionLike $scope, string $type): array
    {
        $found = [];
        $roots = $scope instanceof ArrowFunction ? [$scope->expr] : ($scope->getStmts() ?? []);

        foreach ($roots as $root) {
            self::walk($root, function (Node $node) use ($type, &$found): void {
                if ($node instanceof $type) {
                    $found[] = $node;
                }
            }, true);
        }

        return $found;
    }

    /**
     * @param  callable(Node, list<Node>): void  $visit
     */
    private static function walk(Node $root, callable $visit, bool $ownScopeOnly = false): void
    {
        $visitor = new class($visit, $ownScopeOnly) extends NodeVisitorAbstract
        {
            /** @var list<Node> */
            private array $ancestors = [];

            /** @var callable(Node, list<Node>): void */
            private $visit;

            /** @param  callable(Node, list<Node>): void  $visit */
            public function __construct(callable $visit, private readonly bool $ownScopeOnly)
            {
                $this->visit = $visit;
            }

            public function enterNode(Node $node): ?int
            {
                if ($this->ownScopeOnly && ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Function_ || $node instanceof ClassLike)) {
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }

                ($this->visit)($node, $this->ancestors);
                $this->ancestors[] = $node;

                return null;
            }

            public function leaveNode(Node $node): null
            {
                if ($this->ancestors !== [] && end($this->ancestors) === $node) {
                    array_pop($this->ancestors);
                }

                return null;
            }
        };

        new NodeTraverser($visitor)->traverse([$root]);
    }
}
