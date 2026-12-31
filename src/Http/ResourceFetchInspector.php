<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;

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

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;
        $members = ClassMember::of($class);
        $relations = RelationMethods::reachableFrom($class, $members);
        $findings = [];

        foreach ($members as $member) {
            $violations = $member->leftmostViolationPerLine(
                fn (Node $node, array $ancestors): ?string => $this->describe($node, $ancestors, $class, $relations),
            );

            foreach ($violations as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf(
                        'Expecting %s to fetch nothing, but %s %s on line %d. Load the data in the controller, eager-loading the relations it needs, and pass it in instead.',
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

        if (isset($relations[$name]) && $node->args === [] && ! $this->isNotAModel($node->var, $ancestors)) {
            return sprintf('calls ->%s(), a relationship of %s,', $node->name->toString(), implode(' or ', $relations[$name]));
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
     * @param  list<Node>  $ancestors
     */
    private function isNotAModel(Expr $receiver, array $ancestors): bool
    {
        if ($receiver instanceof FuncCall) {
            return $receiver->name instanceof Name && in_array($receiver->name->toLowerString(), self::NON_MODEL_FUNCTIONS, true);
        }

        if (! $receiver instanceof Variable || ! is_string($receiver->name)) {
            return false;
        }

        foreach (array_reverse($ancestors) as $ancestor) {
            if (! $ancestor instanceof FunctionLike) {
                continue;
            }

            $param = array_find($ancestor->getParams(), fn (Param $param): bool => $param->var instanceof Variable && $param->var->name === $receiver->name);

            if ($param !== null) {
                return RelationMethods::typedAsNoModel($param);
            }

            if (! $ancestor instanceof ArrowFunction && ! $ancestor instanceof Closure) {
                return false;
            }
        }

        return false;
    }
}
