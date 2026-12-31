<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use ReflectionClass;

final readonly class ClassMember
{
    /** @var list<string> */
    private const array NO_NAMES = [];

    private function __construct(
        public string $label,
        public string $file,
        public Node $node,
        public string $declaringClass,
    ) {}

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<self>
     */
    public static function of(ReflectionClass $class): array
    {
        $members = [];

        foreach (self::declarations($class, []) as [$file, $declaration]) {
            foreach ($declaration->stmts as $statement) {
                $label = self::describe($statement);

                if ($label !== null) {
                    $members[] = new self($label, $file, $statement, $declaration->namespacedName?->toString() ?? $class->getName());
                }
            }
        }

        return $members;
    }

    /**
     * @param  callable(Node, list<Node>): ?string  $describe
     * @return list<array{string, int}>
     */
    public function leftmostViolationPerLine(callable $describe): array
    {
        $visitor = new class($describe) extends NodeVisitorAbstract
        {
            /** @var array<int, array{string, int, int}> */
            public array $found = [];

            /** @var list<Node> */
            private array $ancestors = [];

            /** @var callable(Node, list<Node>): ?string */
            private $describe;

            /** @param  callable(Node, list<Node>): ?string  $describe */
            public function __construct(callable $describe)
            {
                $this->describe = $describe;
            }

            public function enterNode(Node $node): null
            {
                $description = ($this->describe)($node, $this->ancestors);
                $at = $this->locate($node);
                $line = $at->getStartLine();
                $position = $at->getStartFilePos();

                if ($description !== null && (! isset($this->found[$line]) || $position < $this->found[$line][2])) {
                    $this->found[$line] = [$description, $line, $position];
                }

                $this->ancestors[] = $node;

                return null;
            }

            public function leaveNode(Node $node): null
            {
                array_pop($this->ancestors);

                return null;
            }

            /**
             * A chained call starts where its chain starts, so it is placed at its own method name.
             */
            private function locate(Node $node): Node
            {
                if (($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) && $node->name instanceof Identifier) {
                    return $node->name;
                }

                return $node;
            }
        };

        new NodeTraverser($visitor)->traverse([$this->node]);
        ksort($visitor->found);

        return array_values(array_map(fn (array $found): array => [$found[0], $found[1]], $visitor->found));
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    public function describedIn(ReflectionClass $class): string
    {
        return strcasecmp($this->declaringClass, $class->getName()) === 0
            ? $this->label
            : sprintf('%s in trait %s', $this->label, $this->declaringClass);
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<string>
     */
    public static function imports(ReflectionClass $class): array
    {
        $file = $class->getFileName();

        if ($file === false) {
            return self::NO_NAMES;
        }

        $names = [];

        foreach ((new NodeFinder)->findInstanceOf(MethodSource::parseFile($file), Node\Stmt\Use_::class) as $use) {
            if ($use->type !== Node\Stmt\Use_::TYPE_NORMAL) {
                continue;
            }

            foreach ($use->uses as $item) {
                $names[] = $item->name->toString();
            }
        }

        foreach ((new NodeFinder)->findInstanceOf(MethodSource::parseFile($file), Node\Stmt\GroupUse::class) as $group) {
            foreach ($group->uses as $item) {
                if ($group->type === Node\Stmt\Use_::TYPE_NORMAL || $item->type === Node\Stmt\Use_::TYPE_NORMAL) {
                    $names[] = $group->prefix->toString().'\\'.$item->name->toString();
                }
            }
        }

        return $names;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @param  array<string, true>  $seen
     * @return list<array{string, ClassLike}>
     */
    private static function declarations(ReflectionClass $class, array $seen): array
    {
        $found = [];
        $queue = [$class];

        while ($queue !== []) {
            $current = array_shift($queue);
            $key = strtolower($current->getName());

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $declaration = self::declaration($current);

            if ($declaration !== null) {
                $found[] = $declaration;
            }

            array_push($queue, ...array_values($current->getTraits()));
        }

        return $found;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return array{string, ClassLike}|null
     */
    private static function declaration(ReflectionClass $class): ?array
    {
        $file = $class->getFileName();
        $line = $class->getStartLine();

        if ($file === false || $line === false) {
            return null;
        }

        /** @var list<ClassLike> $candidates */
        $candidates = (new NodeFinder)->findInstanceOf(MethodSource::parseFile($file), ClassLike::class);

        foreach ($candidates as $candidate) {
            if (strcasecmp($candidate->namespacedName?->toString() ?? '', $class->getName()) === 0) {
                return [$file, $candidate];
            }
        }

        return null;
    }

    private static function describe(Node $statement): ?string
    {
        return match (true) {
            $statement instanceof ClassMethod => $statement->name->toString().'()',
            $statement instanceof Property => 'property $'.$statement->props[0]->name->toString(),
            $statement instanceof ClassConst => 'constant '.$statement->consts[0]->name->toString(),
            $statement instanceof EnumCase => 'case '.$statement->name->toString(),
            default => null,
        };
    }
}
