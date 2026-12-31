<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use Illuminate\Contracts\Validation\InvokableRule;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;
use ReflectionType;

final readonly class ResourceFetchInspector implements LocatingInspector
{
    /**
     * @var list<string>
     */
    private const array LOADING_METHODS = [
        'fresh',
        'getquery',
        'load',
        'loadaggregate',
        'loadavg',
        'loadcount',
        'loadexists',
        'loadmax',
        'loadmin',
        'loadmissing',
        'loadmorph',
        'loadmorphcount',
        'loadsum',
        'newmodelquery',
        'newquery',
        'newquerywithoutscopes',
        'refresh',
        'tobase',
    ];

    /**
     * @var list<string>
     */
    private const array NON_MODEL_FUNCTIONS = ['auth', 'request'];

    private const string JSON_RESOURCE = 'Illuminate\\Http\\Resources\\Json\\JsonResource';

    /**
     * @var list<class-string>
     */
    private const array RULE_CONTRACTS = [ValidationRule::class, Rule::class, InvokableRule::class];

    private const string RESOURCE_ADVICE = 'Load the data in the controller, eager-loading the relations it needs, and pass it in instead.';

    private const string RULE_ADVICE = "Move the check into a precondition of the write's action, which reads under the action's lock, or pass the loaded value in from the form request.";

    private const string ADVICE = "Pass in the data it reads, loaded by its caller. A check that must hold when a write runs belongs in a precondition of the write's action.";

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;
        $members = ClassMember::of($class);
        $relations = RelationMethods::reachableFrom($class, $members);
        $advice = $this->advice($class);
        $findings = [];

        foreach ($members as $member) {
            $violations = $member->leftmostViolationPerLine(
                fn (Node $node, array $ancestors): ?string => $this->describe($node, $ancestors, $class, $relations),
            );

            foreach ($violations as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf(
                        'Expecting %s to fetch nothing, but %s %s on line %d. %s',
                        $class->getName(),
                        $member->describedIn($class),
                        $what,
                        $line,
                        $advice,
                    ),
                    $member->file,
                    $line,
                );
            }
        }

        return $findings;
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function advice(ReflectionClass $class): string
    {
        return match (true) {
            ClassAncestry::extends($class->getName(), self::JSON_RESOURCE) => self::RESOURCE_ADVICE,
            array_any(self::RULE_CONTRACTS, fn (string $contract): bool => $class->implementsInterface($contract)) => self::RULE_ADVICE,
            default => self::ADVICE,
        };
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     * @param  array<string, list<string>>  $relations
     */
    private function describe(Node $node, array $ancestors, ReflectionClass $class, array $relations): ?string
    {
        if ($node instanceof StaticCall) {
            return $this->staticCall($node, $class);
        }

        if (! ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) || ! $node->name instanceof Identifier) {
            return null;
        }

        $name = $node->name->toLowerString();

        if (in_array($name, self::LOADING_METHODS, true)) {
            return sprintf('calls ->%s()', $node->name->toString());
        }

        $types = $this->declaredTypes($node->var, $ancestors, $class);

        if (isset($relations[$name]) && $node->args === [] && ! $this->isNotAModel($node->var, $types)) {
            return sprintf('calls ->%s(), a relationship of %s,', $node->name->toString(), implode(' or ', $relations[$name]));
        }

        $held = $this->declaredTypes($node->var, $ancestors, $class, false);

        if ($held !== null && array_any($held, ClassNames::isQueryBuilder(...))) {
            return sprintf('calls ->%s() on %s, a query builder,', $node->name->toString(), $this->shown($node->var));
        }

        return null;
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
        $shown = match (true) {
            $call->class instanceof Name => $call->class->getLast(),
            $call->class instanceof Variable && is_string($call->class->name) => '$'.$call->class->name,
            default => '(a class)',
        };
        $described = sprintf('calls %s::%s()', $shown, $call->name->toString());

        return match (true) {
            $call->name->toLowerString() === 'query' => $described,
            $target === null => null,
            ClassNames::isDatabaseFacade($target) => in_array($call->name->toLowerString(), ClassNames::NON_QUERYING_DB_METHODS, true) ? null : $described,
            ClassNames::isModel($target) => $described,
            default => null,
        };
    }

    /**
     * @param  list<string>|null  $types
     */
    private function isNotAModel(Expr $receiver, ?array $types): bool
    {
        if ($receiver instanceof FuncCall) {
            return $receiver->name instanceof Name && in_array($receiver->name->toLowerString(), self::NON_MODEL_FUNCTIONS, true);
        }

        return $types !== null && ! array_any($types, ClassNames::isModel(...));
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     * @return list<string>|null
     */
    private function declaredTypes(Expr $receiver, array $ancestors, ReflectionClass $class, bool $closureParams = true): ?array
    {
        if ($receiver instanceof Clone_) {
            return $this->declaredTypes($receiver->expr, $ancestors, $class, $closureParams);
        }

        if ($receiver instanceof PropertyFetch || $receiver instanceof NullsafePropertyFetch) {
            return $this->propertyTypes($receiver, $class);
        }

        if (! $receiver instanceof Variable || ! is_string($receiver->name) || $receiver->name === 'this') {
            return null;
        }

        foreach (array_reverse($ancestors) as $ancestor) {
            if (! $ancestor instanceof FunctionLike) {
                continue;
            }

            $param = array_find($ancestor->getParams(), fn (Param $param): bool => $param->var instanceof Variable && $param->var->name === $receiver->name);

            $isClosure = $ancestor instanceof ArrowFunction || $ancestor instanceof Closure;

            if ($param !== null) {
                return $param->type instanceof Node && ($closureParams || ! $isClosure) ? RelationMethods::nodeTypeNames($param->type) : null;
            }

            if (! $isClosure) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<string>|null
     */
    private function propertyTypes(PropertyFetch|NullsafePropertyFetch $fetch, ReflectionClass $class): ?array
    {
        if (! $fetch->var instanceof Variable || $fetch->var->name !== 'this' || ! $fetch->name instanceof Identifier || ! $class->hasProperty($fetch->name->toString())) {
            return null;
        }

        $type = $class->getProperty($fetch->name->toString())->getType();

        return $type instanceof ReflectionType ? RelationMethods::typeNames($type) : null;
    }

    private function shown(Expr $receiver): string
    {
        return match (true) {
            $receiver instanceof Clone_ => $this->shown($receiver->expr),
            $receiver instanceof Variable && is_string($receiver->name) => '$'.$receiver->name,
            ($receiver instanceof PropertyFetch || $receiver instanceof NullsafePropertyFetch) && $receiver->name instanceof Identifier => '$this->'.$receiver->name->toString(),
            default => 'a query',
        };
    }
}
