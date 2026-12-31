<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Http;

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\ClassNames;
use Dashworthy\PestPluginArchRails\Core\Finding;
use Dashworthy\PestPluginArchRails\Core\LineFinder;
use Dashworthy\PestPluginArchRails\Core\LocatingInspector;
use Illuminate\Support\Facades\Validator;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\NodeFinder;
use PHPUnit\Architecture\Elements\ObjectDescription;
use ReflectionClass;

final readonly class ValidationExceptionInspector implements LocatingInspector
{
    private const string VALIDATION_EXCEPTION = 'Illuminate\\Validation\\ValidationException';

    private const string VALIDATOR_FACADE = Validator::class;

    private const string THROW_FIX = 'Throw any other exception, and let the controller or form request turn it into a field\'s error';

    private const string VALIDATE_FIX = 'Validate the input in a form request, or check the validator\'s fails() and throw any other exception';

    /**
     * @var list<string>
     */
    private const array VALIDATING_METHODS = ['validate', 'validatewithbag'];

    /**
     * @var list<string>
     */
    private const array THROWING_HELPERS = ['throw_if', 'throw_unless'];

    public function __invoke(ObjectDescription $object): ?string
    {
        return ($this->findings($object)[0] ?? null)?->message;
    }

    public function findings(ObjectDescription $object): array
    {
        $class = $object->reflectionClass;
        $findings = [];
        $extended = $this->extendedValidationException($class);

        if ($extended !== null) {
            $file = (string) $class->getFileName();

            $findings[] = new Finding(
                sprintf('Expecting %s to throw no ValidationException, but it extends %s. Extend another exception.', $class->getName(), $extended),
                $file,
                LineFinder::declaration()($file),
            );
        }

        foreach (ClassMember::of($class) as $member) {
            $violations = $member->leftmostViolationPerLine(
                fn (Node $node, array $ancestors): ?string => $this->describe($node, $ancestors, $class),
            );

            foreach ($violations as [$what, $line]) {
                $findings[] = new Finding(
                    sprintf(
                        'Expecting %s to throw no ValidationException, but %s line %d %s.',
                        $class->getName(),
                        $member->describedIn($class),
                        $line,
                        $what,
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
    private function extendedValidationException(ReflectionClass $class): ?string
    {
        $parent = $class->getParentClass();

        if ($parent === false || ! ClassAncestry::extends($parent->getName(), self::VALIDATION_EXCEPTION)) {
            return null;
        }

        return strcasecmp($parent->getName(), self::VALIDATION_EXCEPTION) === 0
            ? self::VALIDATION_EXCEPTION
            : sprintf('%s, which extends %s', $parent->getName(), self::VALIDATION_EXCEPTION);
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     */
    private function describe(Node $node, array $ancestors, ReflectionClass $class): ?string
    {
        return match (true) {
            $node instanceof New_ => $this->creation($node, $ancestors, $class),
            $node instanceof StaticCall => $this->staticCall($node, $class),
            $node instanceof FuncCall => $this->throwingHelper($node, $class),
            $node instanceof Throw_ => $this->rethrow($node, $ancestors, $class),
            $node instanceof MethodCall, $node instanceof NullsafeMethodCall => $this->validatorCall($node, $ancestors),
            default => null,
        };
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     */
    private function creation(New_ $new, array $ancestors, ReflectionClass $class): ?string
    {
        $target = ClassNames::resolve($new->class, $class);

        if ($target === null || ! $this->isValidationException($target)) {
            return null;
        }

        return sprintf(
            '%s new %s()%s. %s',
            end($ancestors) instanceof Throw_ ? 'throws' : 'creates',
            $this->shortName($target),
            $this->subclassNote($target),
            self::THROW_FIX,
        );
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

        if ($this->isValidatorFacade($target) && in_array($call->name->toLowerString(), self::VALIDATING_METHODS, true)) {
            return sprintf('calls Validator::%s(). %s', $call->name->toString(), self::VALIDATE_FIX);
        }

        if (! $this->isValidationException($target)) {
            return null;
        }

        return sprintf('calls %s::%s()%s. %s', $this->shortName($target), $call->name->toString(), $this->subclassNote($target), self::THROW_FIX);
    }

    /**
     * @param  ReflectionClass<object>  $class
     */
    private function throwingHelper(FuncCall $call, ReflectionClass $class): ?string
    {
        if (! $call->name instanceof Name || ! in_array(strtolower(ltrim($call->name->toString(), '\\')), self::THROWING_HELPERS, true)) {
            return null;
        }

        $classString = $this->classString($this->exceptionArgument($call), $class);

        if ($classString === null || ! $this->isValidationException($classString[0])) {
            return null;
        }

        return sprintf('calls %s() with %s%s. %s', $call->name->toString(), $classString[1], $this->subclassNote($classString[0]), self::THROW_FIX);
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return array{string, string}|null
     */
    private function classString(?Expr $exception, ReflectionClass $class): ?array
    {
        if ($exception instanceof String_ && $exception->value !== '') {
            return [ltrim($exception->value, '\\'), sprintf("'%s'", $exception->value)];
        }

        if (! $exception instanceof ClassConstFetch || ! $exception->name instanceof Identifier || $exception->name->toLowerString() !== 'class') {
            return null;
        }

        $target = ClassNames::resolve($exception->class, $class);

        return $target === null ? null : [$target, $this->shortName($target).'::class'];
    }

    private function exceptionArgument(FuncCall $call): ?Expr
    {
        foreach ($call->args as $position => $argument) {
            if (! $argument instanceof Arg) {
                return null;
            }

            if ($argument->name instanceof Identifier ? $argument->name->toString() === 'exception' : $position === 1) {
                return $argument->value;
            }
        }

        return null;
    }

    /**
     * @param  list<Node>  $ancestors
     * @param  ReflectionClass<object>  $class
     */
    private function rethrow(Throw_ $throw, array $ancestors, ReflectionClass $class): ?string
    {
        if (! $throw->expr instanceof Variable || ! is_string($throw->expr->name)) {
            return null;
        }

        $name = $throw->expr->name;

        foreach (array_reverse($ancestors) as $ancestor) {
            if ($ancestor instanceof Catch_ && $ancestor->var instanceof Variable && $ancestor->var->name === $name) {
                return $this->rethrown($name, $ancestor->types, $class);
            }

            if (! $ancestor instanceof FunctionLike) {
                continue;
            }

            $param = array_find($ancestor->getParams(), fn (Param $param): bool => $param->var instanceof Variable && $param->var->name === $name);

            if ($param !== null) {
                return $this->rethrown($name, (new NodeFinder)->findInstanceOf($param->type === null ? [] : [$param->type], Name::class), $class);
            }

            if (! $ancestor instanceof ArrowFunction) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  array<Name>  $types
     * @param  ReflectionClass<object>  $class
     */
    private function rethrown(string $variable, array $types, ReflectionClass $class): ?string
    {
        foreach ($types as $type) {
            $target = ClassNames::resolve($type, $class);

            if ($target !== null && $this->isValidationException($target)) {
                return sprintf('throws $%s, a %s%s. %s', $variable, $this->shortName($target), $this->subclassNote($target), self::THROW_FIX);
            }
        }

        return null;
    }

    /**
     * @param  list<Node>  $ancestors
     */
    private function validatorCall(MethodCall|NullsafeMethodCall $call, array $ancestors): ?string
    {
        if (! $call->name instanceof Identifier || ! in_array($call->name->toLowerString(), self::VALIDATING_METHODS, true)) {
            return null;
        }

        $method = $call->name->toString();
        $made = $this->validatorMadeBy($call->var);

        if ($made !== null) {
            return sprintf('calls %s->%s(). %s', $made, $method, self::VALIDATE_FIX);
        }

        $assigned = $this->validatorAssignedTo($call->var, $ancestors);

        return $assigned === null ? null : sprintf('calls $%s->%s(), and $%1$s is a validator from %s. %s', $assigned[0], $method, $assigned[1], self::VALIDATE_FIX);
    }

    private function validatorMadeBy(Expr $receiver): ?string
    {
        while ($receiver instanceof MethodCall || $receiver instanceof NullsafeMethodCall) {
            $receiver = $receiver->var;
        }

        return match (true) {
            $receiver instanceof StaticCall && $receiver->class instanceof Name && $this->isValidatorFacade($receiver->class->toString())
                && $receiver->name instanceof Identifier && $receiver->name->toLowerString() === 'make' => 'Validator::make()',
            $receiver instanceof FuncCall && $receiver->name instanceof Name && strtolower(ltrim($receiver->name->toString(), '\\')) === 'validator' => 'validator()',
            default => null,
        };
    }

    /**
     * @param  list<Node>  $ancestors
     * @return array{string, string}|null
     */
    private function validatorAssignedTo(Expr $receiver, array $ancestors): ?array
    {
        if (! $receiver instanceof Variable || ! is_string($receiver->name)) {
            return null;
        }

        $scope = array_find(array_reverse($ancestors), fn (Node $ancestor): bool => $ancestor instanceof FunctionLike);

        if (! $scope instanceof FunctionLike) {
            return null;
        }

        /** @var list<Assign> $assignments */
        $assignments = (new NodeFinder)->findInstanceOf($scope->getStmts() ?? [], Assign::class);

        foreach ($assignments as $assignment) {
            if ($assignment->var instanceof Variable && $assignment->var->name === $receiver->name) {
                $made = $this->validatorMadeBy($assignment->expr);

                if ($made !== null) {
                    return [$receiver->name, $made];
                }
            }
        }

        return null;
    }

    private function isValidationException(string $class): bool
    {
        return ClassAncestry::extends($class, self::VALIDATION_EXCEPTION);
    }

    private function isValidatorFacade(string $class): bool
    {
        return in_array(strtolower(ltrim($class, '\\')), [strtolower(self::VALIDATOR_FACADE), 'validator'], true);
    }

    private function shortName(string $class): string
    {
        return substr($class, (int) strrpos('\\'.$class, '\\'));
    }

    private function subclassNote(string $class): string
    {
        return strcasecmp(ltrim($class, '\\'), self::VALIDATION_EXCEPTION) === 0
            ? ''
            : sprintf(', and %s is a ValidationException', $this->shortName($class));
    }
}
