<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\MethodSource;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionException;
use Throwable;

final class RuleSources
{
    private const string FORM_REQUEST = 'Illuminate\\Foundation\\Http\\FormRequest';

    private const string RULES_METHOD = 'rules';

    /**
     * @var list<string>
     */
    private const array RULE_CONTRACTS = [
        'illuminate\\contracts\\validation\\invokablerule',
        'illuminate\\contracts\\validation\\rule',
        'illuminate\\contracts\\validation\\validationrule',
    ];

    /**
     * @var array<string, true>
     */
    private array $visited = [];

    /**
     * @var list<array{Node, string, string}>
     */
    private array $sources = [];

    /**
     * @param  ReflectionClass<object>  $request
     */
    private function __construct(private readonly ReflectionClass $request) {}

    /**
     * @param  ReflectionClass<object>  $request
     * @return list<array{Node, string, string}>
     */
    public static function of(ReflectionClass $request): array
    {
        $sources = new self($request);
        $sources->addHierarchy();
        $sources->follow($request, self::RULES_METHOD, $request, $request->getShortName());

        return $sources->sources;
    }

    private function addHierarchy(): void
    {
        $class = $this->request;

        while ($class instanceof ReflectionClass && strcasecmp($class->getName(), self::FORM_REQUEST) !== 0 && self::isProjectCode($class)) {
            $isRequest = $class->getName() === $this->request->getName();

            $this->addDeclaration($class, $isRequest ? $class->getShortName() : sprintf('%s (a class it extends)', $class->getShortName()));
            $this->addTraits($class, $isRequest ? 'it' : $class->getShortName());

            $class = $class->getParentClass();
        }
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function addTraits(ReflectionClass $class, string $user): void
    {
        foreach ($class->getTraits() as $trait) {
            $key = 'trait '.strtolower($trait->getName());

            if (isset($this->visited[$key]) || ! self::isProjectCode($trait)) {
                continue;
            }

            $this->visited[$key] = true;
            $this->addDeclaration($trait, sprintf('%s (a trait %s uses)', $trait->getShortName(), $user));
            $this->addTraits($trait, $trait->getShortName());
        }
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function addDeclaration(ReflectionClass $class, string $where): void
    {
        $file = (string) $class->getFileName();

        /** @var list<ClassLike> $declarations */
        $declarations = (new NodeFinder)->findInstanceOf(MethodSource::parseFile($file), ClassLike::class);

        foreach ($declarations as $declaration) {
            if (strcasecmp($declaration->namespacedName?->toString() ?? '', $class->getName()) === 0) {
                $this->sources[] = [$declaration, $file, $where];

                return;
            }
        }
    }

    /**
     * @param  ReflectionClass<object>  $lookup
     * @param  ReflectionClass<object>  $context
     */
    private function follow(ReflectionClass $lookup, string $name, ReflectionClass $context, string $where): void
    {
        $key = strtolower(sprintf('%s::%s in %s', $lookup->getName(), $name, $context->getName()));

        if (isset($this->visited[$key])) {
            return;
        }

        $this->visited[$key] = true;

        try {
            $declaring = $lookup->getMethod($name)->getDeclaringClass();
        } catch (ReflectionException) {
            return;
        }

        $source = MethodSource::find($lookup, $name);

        if (! $source instanceof MethodSource || self::isVendor($source->file)) {
            return;
        }

        $this->sources[] = [$source->node, $source->file, $where];
        $caller = $context->getName() === $this->request->getName() ? 'it' : $context->getShortName();

        foreach ((new NodeFinder)->find($source->node, fn (Node $node): bool => $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall || $node instanceof New_) as $call) {
            if ($call instanceof New_) {
                $this->followNew($call, $declaring, $context, $caller);
            } elseif ($call instanceof StaticCall) {
                $this->followStatic($call, $declaring, $context, $where, $caller);
            } elseif (($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->var instanceof Variable && $call->var->name === 'this' && $call->name instanceof Identifier) {
                $this->follow($context, $call->name->toString(), $context, $where);
            }
        }
    }

    /**
     * @param  ReflectionClass<object>  $declaring
     * @param  ReflectionClass<object>  $context
     */
    private function followStatic(StaticCall $call, ReflectionClass $declaring, ReflectionClass $context, string $where, string $caller): void
    {
        if (! $call->class instanceof Name || ! $call->name instanceof Identifier) {
            return;
        }

        $name = $call->name->toString();
        $lookup = match ($call->class->toLowerString()) {
            'self' => $declaring,
            'static' => $context,
            'parent' => $declaring->getParentClass(),
            default => self::ruleBuilder($call->class->toString()),
        };

        if (! $lookup instanceof ReflectionClass) {
            return;
        }

        if ($call->class->isSpecialClassName()) {
            $this->follow($lookup, $name, $context, $where);
        } else {
            $this->follow($lookup, $name, $lookup, sprintf('%s (a class %s calls)', $lookup->getShortName(), $caller));
        }
    }

    /**
     * @param  ReflectionClass<object>  $declaring
     * @param  ReflectionClass<object>  $context
     */
    private function followNew(New_ $call, ReflectionClass $declaring, ReflectionClass $context, string $caller): void
    {
        if (! $call->class instanceof Name) {
            return;
        }

        $target = self::ruleBuilder(match ($call->class->toLowerString()) {
            'self' => $declaring->getName(),
            'static' => $context->getName(),
            'parent' => $declaring->getParentClass() === false ? '' : $declaring->getParentClass()->getName(),
            default => $call->class->toString(),
        });

        if (! $target instanceof ReflectionClass) {
            return;
        }

        foreach ($target->getMethods() as $method) {
            $this->follow($target, $method->getName(), $target, sprintf('%s (a class %s creates)', $target->getShortName(), $caller));
        }
    }

    /**
     * @return ReflectionClass<object>|null
     */
    private static function ruleBuilder(string $name): ?ReflectionClass
    {
        try {
            if (! class_exists($name)) {
                return null;
            }

            $class = new ReflectionClass($name);
        } catch (Throwable) {
            return null;
        }

        if (! self::isProjectCode($class) || $class->hasMethod('__invoke')) {
            return null;
        }

        return array_intersect(array_map(strtolower(...), $class->getInterfaceNames()), self::RULE_CONTRACTS) === [] ? $class : null;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private static function isProjectCode(ReflectionClass $class): bool
    {
        $file = $class->getFileName();

        return $file !== false && ! self::isVendor($file);
    }

    private static function isVendor(string $file): bool
    {
        return str_contains(str_replace('\\', '/', $file), '/vendor/');
    }
}
