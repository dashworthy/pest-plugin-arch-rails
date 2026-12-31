<?php

require_once __DIR__.'/../Fixtures/Stubs/framework.php';

use Dashworthy\PestPluginArchRails\Http\ValidationExceptionInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\AliasedRefusalAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\LateOrderRefusal;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\OrderClosed;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\OrderRefusal;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\RefusingPrecondition;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\RefusingWithDomainExceptionAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\TraitRefusingAction;
use Pest\Arch\Exceptions\ArchExpectationFailedException;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $class
 * @return list<string>
 */
function validationExceptionMessages(string $class): array
{
    return array_map(fn ($finding): string => $finding->message, (new ValidationExceptionInspector)->findings(objectDescription($class)));
}

/**
 * @return array<string, array{string, string, string}>
 */
function validationExceptionCases(): array
{
    $fix = "Throw any other exception, and let the controller or form request turn it into a field's error.";
    $validateFix = "Validate the input in a form request, or check the validator's fails() and throw any other exception.";

    return [
        'a static call' => ['withMessages', 'throw ValidationException::withMessages(', "calls ValidationException::withMessages(). {$fix}"],
        'a thrown new' => ['throwsNew', 'throw new ValidationException(', "throws new ValidationException(). {$fix}"],
        'a created new' => ['createsNew', 'return new ValidationException(', "creates new ValidationException(). {$fix}"],
        'throw_if with a class constant' => ['throwIf', 'throw_if($tooMany, ValidationException::class', "calls throw_if() with ValidationException::class. {$fix}"],
        'throw_if with a named exception' => ['throwIfNamed', 'throw_if(condition:', "calls throw_if() with ValidationException::class. {$fix}"],
        'throw_unless with a class-string' => ['throwUnless', 'throw_unless(', "calls throw_unless() with 'Illuminate\\Validation\\ValidationException'. {$fix}"],
        'a static call on a subclass' => ['subclass', 'throw OrderRefusal::withMessages(', "calls OrderRefusal::withMessages(), and OrderRefusal is a ValidationException. {$fix}"],
        'a rethrown catch' => ['rethrow', 'throw $refusal;', "throws \$refusal, a ValidationException. {$fix}"],
        'a rethrown parameter' => ['rethrowParameter', 'throw $given;', "throws \$given, a ValidationException. {$fix}"],
        'Validator::validate()' => ['facadeValidate', 'Validator::validate(', "calls Validator::validate(). {$validateFix}"],
        'Validator::make()->validate()' => ['madeValidate', 'Validator::make($data, [\'name\' => \'required\'])->validate()', "calls Validator::make()->validate(). {$validateFix}"],
        'validator()->validateWithBag()' => ['helperValidate', 'validator($data,', "calls validator()->validateWithBag(). {$validateFix}"],
        'a validator assigned in the method' => ['assignedValidate', '$validator->validate();', "calls \$validator->validate(), and \$validator is a validator from Validator::make(). {$validateFix}"],
    ];
}

it('passes a class that refuses with another exception, catches a ValidationException or checks for one', function (string $class) {
    expect(validationExceptionMessages($class))->toBe([]);
})->with([
    'a domain exception, a catch, an instanceof, fails() and an unknown validate()' => RefusingWithDomainExceptionAction::class,
    'another exception' => OrderClosed::class,
]);

it('reports each way a class refuses with a ValidationException', function (string $member, string $code, string $what) {
    $line = lineOf(RefusingPrecondition::class, $code);

    expect(validationExceptionMessages(RefusingPrecondition::class))
        ->toContain('Expecting '.RefusingPrecondition::class." to throw no ValidationException, but {$member}() line {$line} {$what}");
})->with(validationExceptionCases());

it('reports every refusal, one finding per method', function () {
    expect(validationExceptionMessages(RefusingPrecondition::class))->toHaveCount(count(validationExceptionCases()));
});

it('resolves an aliased import', function () {
    expect((new ValidationExceptionInspector)(objectDescription(AliasedRefusalAction::class)))
        ->toContain('but handle() line '.lineOf(AliasedRefusalAction::class, 'throw Refusal::withMessages(').' calls ValidationException::withMessages().');
});

it('reads the traits a class uses', function () {
    expect((new ValidationExceptionInspector)(objectDescription(TraitRefusingAction::class)))
        ->toContain('but refuse() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions\RefusesInTrait line');
});

it('reports a class that extends ValidationException, directly or through a parent', function (string $class, string $extends) {
    expect((new ValidationExceptionInspector)(objectDescription($class)))
        ->toBe("Expecting {$class} to throw no ValidationException, but it extends {$extends}. Extend another exception.");
})->with([
    'directly' => [OrderRefusal::class, 'Illuminate\Validation\ValidationException'],
    'through a parent' => [LateOrderRefusal::class, OrderRefusal::class.', which extends Illuminate\Validation\ValidationException'],
]);

/**
 * @param  class-string  $class
 */
function validationExceptionFailureLine(string $class): int
{
    try {
        expect($class)->toThrowNoValidationExceptions()->ensureLazyExpectationIsVerified();
    } catch (ArchExpectationFailedException $failure) {
        return $failure->toCollisionEditor()->getLine();
    }

    throw new RuntimeException('expected a failure');
}

it('registers as an arch expectation', function () {
    expect(RefusingWithDomainExceptionAction::class)->toThrowNoValidationExceptions()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(AliasedRefusalAction::class)->toThrowNoValidationExceptions()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'calls ValidationException::withMessages()');
});

it('points the arch failure at the offending line', function () {
    expect(validationExceptionFailureLine(AliasedRefusalAction::class))
        ->toBe(lineOf(AliasedRefusalAction::class, 'throw Refusal::withMessages('));
});

it('points the arch failure at the class when the refusal is in a trait', function () {
    expect(validationExceptionFailureLine(TraitRefusingAction::class))
        ->toBe(lineOf(TraitRefusingAction::class, 'final class TraitRefusingAction'));
});

it('points the arch failure for an extended ValidationException at the class', function () {
    expect(validationExceptionFailureLine(OrderRefusal::class))
        ->toBe(lineOf(OrderRefusal::class, 'class OrderRefusal extends'));
});
