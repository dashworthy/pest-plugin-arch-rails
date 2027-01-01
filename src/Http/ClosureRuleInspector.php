<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPUnit\Architecture\Elements\ObjectDescription;

final readonly class ClosureRuleInspector implements LocatingInspector
{
    private const string CLOSURE = 'Closure';

    private const string RULE = 'Illuminate\\Validation\\Rule';

    private const string RULES_NAMESPACE = 'Illuminate\\Validation\\Rules\\';

    private const string MAKE_A_CLASS = 'Make it a rule class or an after-validator.';

    private const string BUILD_IT_IN_PLACE = 'Build the rule where it is used, or in a method or rule class of its own.';

    private const string GIVE_IT_VALUES = "Give the rule values, not a callback: where('column', \$value), or Rule::in() over a list.";

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $request = $object->reflectionClass->getName();
        $findings = [];

        foreach (RuleSources::of($object->reflectionClass) as [$node, $file, $where]) {
            foreach ($this->closures($node) as $line => [$what, $fix]) {
                $findings[$file.':'.$line] ??= new Finding(
                    sprintf('Expecting %s to build no closure rules, but %s line %d %s. %s', $request, $where, $line, $what, $fix),
                    $file,
                    $line,
                );
            }
        }

        return array_values($findings);
    }

    /**
     * @return array<int, array{string, string}>
     */
    private function closures(Node $node): array
    {
        $finder = new NodeFinder;
        $found = [];

        foreach ($finder->find($node, fn (Node $candidate): bool => $this->describe($candidate) !== null) as $closure) {
            $found[$closure->getStartLine()] ??= [(string) $this->describe($closure), self::MAKE_A_CLASS];
        }

        foreach ($finder->findInstanceOf($node, ArrowFunction::class) as $arrow) {
            if ($finder->findFirst($arrow->expr, $this->buildsRule(...)) instanceof Node) {
                $found[$arrow->getStartLine()] ??= ['builds a rule in an arrow function', self::BUILD_IT_IN_PLACE];
            }
        }

        foreach ($finder->findInstanceOf($node, CallLike::class) as $call) {
            if ($call->isFirstClassCallable() || ! $this->buildsRule($this->chainRoot($call))) {
                continue;
            }

            foreach ($call->getArgs() as $argument) {
                if ($argument->value instanceof ArrowFunction) {
                    $found[$argument->value->getStartLine()] ??= ['hands an arrow function to a rule', self::GIVE_IT_VALUES];
                }
            }
        }

        ksort($found);

        return $found;
    }

    private function describe(Node $node): ?string
    {
        return match (true) {
            $node instanceof Closure => 'builds a closure',
            $node instanceof CallLike && $node->isFirstClassCallable() => 'builds a first-class callable',
            $node instanceof Name && $node->toString() === self::CLOSURE => 'names Closure',
            $node instanceof ArrayItem && $node->value instanceof ArrowFunction => 'lists an arrow function',
            default => null,
        };
    }

    /**
     * A call to Laravel's Rule, or a new Laravel rule object, such as Rule::exists() or new Unique().
     */
    private function buildsRule(Node $node): bool
    {
        return match (true) {
            $node instanceof StaticCall && $node->class instanceof Name => $node->class->toString() === self::RULE,
            $node instanceof New_ && $node->class instanceof Name => str_starts_with($node->class->toString(), self::RULES_NAMESPACE),
            default => false,
        };
    }

    private function chainRoot(Node $node): Node
    {
        while ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            $node = $node->var;
        }

        return $node;
    }
}
