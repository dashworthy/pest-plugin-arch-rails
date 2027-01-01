<?php

require_once __DIR__.'/../Fixtures/Stubs/framework.php';

use Dashworthy\PestPluginArchRails\Http\ClosureRuleInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\ArrowOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\BuildsReferenceRules;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\BuiltOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\CallableOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\CheckedOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\ClosureOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\EachOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\FailTypedOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\HelperOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\NestedTraitOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\PriceOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\PriceRules;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\QueriedOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\ScopedOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\ShipOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\StockRules;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\StoreOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\TraitOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\UniqueOrderRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules\UpdateOrderRequest;
use Pest\Arch\Exceptions\ArchExpectationFailedException;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $request
 * @return list<string>
 */
function closureRuleMessages(string $request): array
{
    return array_map(fn ($finding): string => $finding->message, (new ClosureRuleInspector)->findings(objectDescription($request)));
}

it('passes a request whose rules are strings, Laravel rules and rule classes', function (string $request) {
    expect(closureRuleMessages($request))->toBe([]);
})->with([
    'a rule class, a vendor helper and trait, an arrow function outside a rule list, and a closure in data built outside rules()' => StoreOrderRequest::class,
    'a closure in an after-validator it returns from after() and asks for a limit' => CheckedOrderRequest::class,
    'a Laravel rule given values, and an arrow function that builds no rule inside one' => ScopedOrderRequest::class,
]);

it('reports a closure rule in the request', function () {
    expect((new ClosureRuleInspector)(objectDescription(ClosureOrderRequest::class)))
        ->toBe('Expecting '.ClosureOrderRequest::class.' to build no closure rules, but ClosureOrderRequest line '.lineOf(ClosureOrderRequest::class, 'function ($attribute').' builds a closure. Make it a rule class or an after-validator.');
});

it('reports each kind of closure rule in the request', function (string $request, string $code, string $what) {
    expect(closureRuleMessages($request))
        ->toBe([sprintf('Expecting %s to build no closure rules, but %s line %d %s. Make it a rule class or an after-validator.', $request, class_basename($request), lineOf($request, $code), $what)]);
})->with([
    'a first-class callable' => [CallableOrderRequest::class, '$this->inStock(...)', 'builds a first-class callable'],
    'a parameter typed Closure' => [FailTypedOrderRequest::class, 'Closure $fail', 'names Closure'],
    'an arrow function in a rule list' => [ArrowOrderRequest::class, 'fn ($attribute', 'lists an arrow function'],
]);

it('reports an arrow function that builds a rule, or that a rule is handed, once for the outermost', function (string $request, string $code, string $what, string $fix) {
    expect(closureRuleMessages($request))
        ->toBe([sprintf('Expecting %s to build no closure rules, but %s line %d %s. %s', $request, class_basename($request), lineOf($request, $code), $what, $fix)]);
})->with([
    'an arrow function held in a variable that builds a rule' => [BuiltOrderRequest::class, '$inTeam = fn', 'builds a rule in an arrow function', 'Build the rule where it is used, or in a method or rule class of its own.'],
    'a query constraint handed to Rule::exists(), with one nested inside it' => [QueriedOrderRequest::class, 'where(fn ($query)', 'hands an arrow function to a rule', "Give the rule values, not a callback: where('column', \$value), or Rule::in() over a list."],
    'a query constraint handed to a new Unique' => [UniqueOrderRequest::class, 'where(fn ($query)', 'hands an arrow function to a rule', "Give the rule values, not a callback: where('column', \$value), or Rule::in() over a list."],
    'a callback handed to Rule::forEach()' => [EachOrderRequest::class, 'Rule::forEach(fn', 'hands an arrow function to a rule', "Give the rule values, not a callback: where('column', \$value), or Rule::in() over a list."],
]);

it('reports a closure rule in the traits a request and its parents use', function (string $request, string $where) {
    expect(closureRuleMessages($request))
        ->toBe(["Expecting {$request} to build no closure rules, but {$where} line ".lineOf(BuildsReferenceRules::class, 'function ($attribute').' builds a closure. Make it a rule class or an after-validator.']);
})->with([
    'a trait it uses' => [TraitOrderRequest::class, 'BuildsReferenceRules (a trait it uses)'],
    'a trait another trait uses' => [NestedTraitOrderRequest::class, 'BuildsReferenceRules (a trait BuildsOrderRules uses)'],
    'a trait its parent uses' => [UpdateOrderRequest::class, 'BuildsReferenceRules (a trait BaseOrderRequest uses)'],
]);

it('reports a closure rule in the classes the request calls or creates to build its rules', function (string $request, string $where, string $class) {
    expect(closureRuleMessages($request))
        ->toBe(["Expecting {$request} to build no closure rules, but {$where} line ".lineOf($class, 'function ($attribute').' builds a closure. Make it a rule class or an after-validator.']);
})->with([
    'a static helper it calls' => [HelperOrderRequest::class, 'StockRules (a class it calls)', StockRules::class],
    'a static helper another helper calls, from a method rules() calls' => [ShipOrderRequest::class, 'StockRules (a class ShippingRules calls)', StockRules::class],
    'a builder it creates' => [PriceOrderRequest::class, 'PriceRules (a class it creates)', PriceRules::class],
]);

it('reads a trait on its own, for one that builds rules outside a form request', function () {
    expect(closureRuleMessages(BuildsReferenceRules::class))
        ->toBe(['Expecting '.BuildsReferenceRules::class.' to build no closure rules, but BuildsReferenceRules line '.lineOf(BuildsReferenceRules::class, 'function ($attribute').' builds a closure. Make it a rule class or an after-validator.']);
});

it('registers as an arch expectation', function () {
    expect(StoreOrderRequest::class)->toBuildNoClosureRules()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(TraitOrderRequest::class)->toBuildNoClosureRules()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'BuildsReferenceRules (a trait it uses) line');
});

it('points the arch failure at the closure in the request, or at the request when the closure is elsewhere', function (string $request, int $line) {
    try {
        expect($request)->toBuildNoClosureRules()->ensureLazyExpectationIsVerified();
    } catch (ArchExpectationFailedException $failure) {
        expect($failure->toCollisionEditor()->getLine())->toBe($line);

        return;
    }

    throw new RuntimeException('expected a failure');
})->with([
    'in the request' => [ClosureOrderRequest::class, lineOf(ClosureOrderRequest::class, 'function ($attribute')],
    'in a trait' => [TraitOrderRequest::class, lineOf(TraitOrderRequest::class, 'class TraitOrderRequest')],
]);
