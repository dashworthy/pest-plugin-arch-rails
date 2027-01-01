<?php

use Dashworthy\PestPluginArchRails\Http\ResourceVerbInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\ApprovingOrderController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\BaseOrderController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\DestroyOrderLockController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\OrderController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\StoreController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\StorefrontController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\StoreOrderShipmentController;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\ResourceVerbs\SubmitOrderController;
use PHPUnit\Framework\AssertionFailedError;

it('passes a controller built of resource actions', function (string $controller) {
    expect((new ResourceVerbInspector)(objectDescription($controller)))->toBeNull();
})->with([
    'resource controller with a private helper' => OrderController::class,
    'abstract controller' => BaseOrderController::class,
]);

it('reports an invokable controller named for a resource action, naming the action to move it to', function (string $controller, string $message) {
    expect((new ResourceVerbInspector)(objectDescription($controller)))->toBe($message);
})->with([
    'store' => [StoreOrderShipmentController::class, 'Expecting StoreOrderShipmentController to be a resource controller, but it is invokable. Move __invoke() to OrderShipmentController::store().'],
    'destroy' => [DestroyOrderLockController::class, 'Expecting DestroyOrderLockController to be a resource controller, but it is invokable. Move __invoke() to OrderLockController::destroy().'],
]);

it('reports any other invokable controller', function (string $controller, string $name) {
    expect((new ResourceVerbInspector)(objectDescription($controller)))
        ->toBe("Expecting {$name} to be a resource controller, but it is invokable. Rename __invoke() to index(), show(), create(), store(), edit(), update() or destroy(), on the controller named for the resource it acts on, as OrderReviewController::store() submits an order for review.");
})->with([
    'a domain verb' => [SubmitOrderController::class, 'SubmitOrderController'],
    'a bare verb' => [StoreController::class, 'StoreController'],
    'a verb that runs into a word' => [StorefrontController::class, 'StorefrontController'],
]);

it('reports a public action that is not a resource action', function () {
    expect((new ResourceVerbInspector)(objectDescription(ApprovingOrderController::class)))
        ->toBe('Expecting approve() to be a resource action, but it is none of index, show, create, store, edit, update or destroy. Move it to a controller of its own, named for the resource it acts on.');
});

it('takes its own verbs, in any case', function () {
    $inspector = new ResourceVerbInspector(['Index', 'APPROVE']);

    expect($inspector(objectDescription(ApprovingOrderController::class)))->toBeNull()
        ->and($inspector(objectDescription(OrderController::class)))->toContain('it is none of index or approve.');
});

it('names a single verb without a list', function () {
    expect((new ResourceVerbInspector(['store']))(objectDescription(SubmitOrderController::class)))
        ->toContain('Rename __invoke() to store(), on');
});

it('refuses verbs that would make the rule meaningless', function (array $verbs, string $message) {
    expect(fn () => new ResourceVerbInspector($verbs))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no verbs' => [[], 'must not be empty'],
    'an empty verb' => [[''], "but '' is not"],
    'two words' => [['store order'], "but 'store order' is not"],
    'not a string' => [[1], 'but 1 is not'],
]);

it('registers as an arch expectation', function () {
    expect(OrderController::class)->toUseResourceVerbs()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(StoreOrderShipmentController::class)->toUseResourceVerbs()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'Expecting StoreOrderShipmentController to be a resource controller, but it is invokable.');
});
