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
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPUnit\Architecture\Elements\ObjectDescription;

final readonly class ClosureRuleInspector implements LocatingInspector
{
    private const string CLOSURE = 'Closure';

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $request = $object->reflectionClass->getName();
        $findings = [];

        foreach (RuleSources::of($object->reflectionClass) as [$node, $file, $where]) {
            foreach ($this->closures($node) as $line => $what) {
                $findings[$file.':'.$line] ??= new Finding(
                    sprintf('Expecting %s to build no closure rules, but %s line %d %s. Make it a rule class or an after-validator.', $request, $where, $line, $what),
                    $file,
                    $line,
                );
            }
        }

        return array_values($findings);
    }

    /**
     * @return array<int, string>
     */
    private function closures(Node $node): array
    {
        $found = [];

        foreach ((new NodeFinder)->find($node, fn (Node $candidate): bool => $this->describe($candidate) !== null) as $closure) {
            $found[$closure->getStartLine()] ??= (string) $this->describe($closure);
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
}
