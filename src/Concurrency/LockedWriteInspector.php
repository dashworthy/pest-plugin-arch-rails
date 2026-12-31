<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Concurrency;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PHPUnit\Architecture\Elements\ObjectDescription;

final readonly class LockedWriteInspector implements LocatingInspector
{
    /**
     * @var list<string>
     */
    private const array ROW_WRITES = [
        'decrement',
        'decrementeach',
        'delete',
        'deletequietly',
        'forcedelete',
        'increment',
        'incrementeach',
        'push',
        'restore',
        'save',
        'savequietly',
        'touch',
        'update',
        'updatequietly',
    ];

    /**
     * @var list<string>
     */
    private const array PIVOT_WRITES = ['attach', 'detach', 'sync', 'syncwithoutdetaching', 'toggle', 'updateexistingpivot'];

    /**
     * @var list<string>
     */
    private const array WRITES_WITHOUT_ARGUMENTS = ['delete', 'deletequietly', 'forcedelete', 'push', 'restore'];

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;
        $members = ClassMember::of($class);
        $trace = RowTrace::of($class, $members);
        $findings = [];

        foreach ($members as $member) {
            if (! $member->node instanceof ClassMethod) {
                continue;
            }

            $violations = $member->leftmostViolationPerLine(
                fn (Node $node, array $ancestors): ?string => $this->describe($node, $ancestors, $trace),
            );

            foreach ($violations as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf('Expecting %s to write only rows it locked, but %s line %d %s.', $class->getName(), $member->describedIn($class), $line, $what),
                    $member->file,
                    $line,
                );
            }
        }

        return $findings;
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function describe(Node $node, array $ancestors, RowTrace $trace): ?string
    {
        if (! ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) || ! $node->name instanceof Identifier) {
            return null;
        }

        $write = $node->name->toLowerString();
        $isPivotWrite = in_array($write, self::PIVOT_WRITES, true);

        if (! $isPivotWrite && ! in_array($write, self::ROW_WRITES, true)) {
            return null;
        }

        if (in_array($write, self::WRITES_WITHOUT_ARGUMENTS, true) && $node->args !== []) {
            return null;
        }

        $verdict = $trace->receiver($node->var, $ancestors, $node->name->getStartFilePos(), $isPivotWrite ? RowTrace::RELATION : RowTrace::MODEL);

        if (! $verdict->fails()) {
            return null;
        }

        $receiver = $trace->text($node->var);

        return sprintf('calls %s() on %s%s', $node->name->toString(), $receiver, $verdict->describe($receiver));
    }
}
