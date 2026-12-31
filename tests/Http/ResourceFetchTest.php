<?php

require_once __DIR__.'/../Fixtures/Stubs/framework.php';

use Dashworthy\PestPluginArchRails\Http\ResourceFetchInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\FetchingResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\OrderLineResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\OrderResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\TraitFetchResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\AfterValidators\GivenValuesAfterValidator;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\AfterValidators\QueryingAfterValidator;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\GivenValuesRule;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\InvokableQueryingRule;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\LegacyQueryingRule;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\QueryingRule;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\QueryPassedInRule;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\RelationExistsRule;
use Illuminate\Contracts\Validation\ValidationRule;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $class
 * @return list<string>
 */
function fetchMessages(string $class): array
{
    return array_map(fn ($finding): string => $finding->message, (new ResourceFetchInspector)->findings(objectDescription($class)));
}

/**
 * @return array<string, array{string, string}>
 */
function fetchCases(): array
{
    return [
        'a static call on a model' => ['staticModelCall', 'calls Order::find()'],
        'any static call on a model' => ['staticStatuses', 'calls Order::statuses()'],
        '::query() on anything' => ['queryOnAnything', 'calls ReportQuery::query()'],
        'the DB facade' => ['databaseFacade', 'calls DB::table()'],
        'loadCount' => ['loadCount', 'calls ->loadCount()'],
        'loadMissing' => ['loadMissing', 'calls ->loadMissing()'],
        'fresh' => ['fresh', 'calls ->fresh()'],
        'a relation through @mixin' => ['relationThroughMixin', 'calls ->lines(), a relationship of Order,'],
        'a relation with no terminal method' => ['relationWithoutTerminal', 'calls ->lines(), a relationship of Order,'],
        'a relation on a typed property' => ['relationOnProperty', 'calls ->user(), a relationship of Order,'],
        'a relation inside a closure' => ['relationInClosure', 'calls ->lines(), a relationship of Order,'],
        'a nullsafe relation' => ['nullsafeRelation', 'calls ->lines(), a relationship of Order,'],
    ];
}

it('passes a resource that only shapes what it was given', function (string $resource) {
    expect(fetchMessages($resource))->toBe([]);
})->with([
    'loaded relations, model methods, a typed request and a nested resource' => OrderResource::class,
    'a relation read as a property' => OrderLineResource::class,
]);

it('reports each way a resource fetches', function (string $member, string $what) {
    expect(implode("\n", fetchMessages(FetchingResource::class)))
        ->toContain("but {$member}() {$what} on line");
})->with(fetchCases());

it('reports every fetch, one finding per method', function () {
    expect(fetchMessages(FetchingResource::class))->toHaveCount(count(fetchCases()));
});

it('names the resource and tells the developer where to load the data', function () {
    expect((new ResourceFetchInspector)(objectDescription(FetchingResource::class)))
        ->toStartWith('Expecting '.FetchingResource::class.' to fetch nothing, but staticModelCall() calls Order::find() on line '.lineOf(FetchingResource::class, 'return Order::find(1);').'.')
        ->toEndWith('Load the data in the controller, eager-loading the relations it needs, and pass it in instead.');
});

it('reads the traits a resource uses', function () {
    expect((new ResourceFetchInspector)(objectDescription(TraitFetchResource::class)))
        ->toContain('latest() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\FetchesInTrait calls Order::query()');
});

it('registers as an arch expectation', function () {
    expect(OrderResource::class)->toFetchNothing()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(FetchingResource::class)->toFetchNothing()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'calls Order::find()');
});

it('passes a rule or after-validator that only reads what it was given', function (string $class) {
    expect(fetchMessages($class))->toBe([]);
})->with([
    'a rule counting a collection it was given' => GivenValuesRule::class,
    'an after-validator calling a request typed as no model' => GivenValuesAfterValidator::class,
]);

it('reports each way a rule queries', function (string $rule, string $what) {
    expect(implode("\n", fetchMessages($rule)))->toContain("but validate() {$what} on line");
})->with([
    'a query on a model' => [QueryingRule::class, 'calls Order::query()'],
    'a relation ending in exists()' => [RelationExistsRule::class, 'calls ->lines(), a relationship of Order,'],
    'a query builder it was given' => [QueryPassedInRule::class, 'calls ->count() on $this->orders, a query builder,'],
    'a clone of a query builder it was given' => [QueryPassedInRule::class, 'calls ->whereKey() on $this->orders, a query builder,'],
]);

it('reports a query it was given, but not the query a callback of that query is handed', function () {
    expect(fetchMessages(QueryPassedInRule::class))->toHaveCount(3)
        ->and(implode("\n", fetchMessages(QueryPassedInRule::class)))->not->toContain('$query');
});

it('tells a rule to move its check into a precondition of the action', function (string $rule) {
    expect((new ResourceFetchInspector)(objectDescription($rule)))
        ->toEndWith("Move the check into a precondition of the write's action, which reads under the action's lock, or pass the loaded value in from the form request.");
})->with([
    'ValidationRule' => QueryingRule::class,
    'Rule' => LegacyQueryingRule::class,
    'InvokableRule' => InvokableQueryingRule::class,
]);

it('tells a class with no base type, such as an after-validator, to be given its data', function () {
    expect((new ResourceFetchInspector)(objectDescription(QueryingAfterValidator::class)))
        ->toBe('Expecting '.QueryingAfterValidator::class.' to fetch nothing, but __invoke() calls OrderLine::query() on line '.lineOf(QueryingAfterValidator::class, 'OrderLine::query()').". Pass in the data it reads, loaded by its caller. A check that must hold when a write runs belongs in a precondition of the write's action.");
});

it('checks the rules and after-validators an arch chain selects', function () {
    expect(fn () => expect('Dashworthy\\PestPluginArchRails\\Tests\\Fixtures\\Validation')->classes()->implementing(ValidationRule::class)->toFetchNothing()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'Rule to fetch nothing');

    expect(fn () => expect('Dashworthy\\PestPluginArchRails\\Tests\\Fixtures\\Validation\\AfterValidators')->classes()->toFetchNothing()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, QueryingAfterValidator::class.' to fetch nothing');
});
