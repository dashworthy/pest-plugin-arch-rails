<?php

use Dashworthy\PestPluginArchRails\Http\ResourceFetchInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\FetchingResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\OrderLineResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\OrderResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\TraitFetchResource;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $class
 * @return list<string>
 */
function fetchMessages(string $class): array
{
    return array_map(fn ($finding): string => $finding->message, (new ResourceFetchInspector)->findings(objectDescription($class)));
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
})->with([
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
]);

it('reports every fetch, one finding per method', function () {
    expect(fetchMessages(FetchingResource::class))->toHaveCount(12);
});

it('names the resource and tells the developer where to load the data', function () {
    expect((new ResourceFetchInspector)(objectDescription(FetchingResource::class)))
        ->toStartWith('Expecting '.FetchingResource::class.' to fetch nothing, but staticModelCall() calls Order::find() on line 21.')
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
