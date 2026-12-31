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

it('passes a controller named or built for resource actions', function (string $controller) {
    expect((new ResourceVerbInspector)(objectDescription($controller)))->toBeNull();
})->with([
    'invokable store' => StoreOrderShipmentController::class,
    'invokable destroy' => DestroyOrderLockController::class,
    'resource controller with a private helper' => OrderController::class,
    'abstract controller' => BaseOrderController::class,
]);

it('reports an invokable controller whose name starts with no resource verb', function (string $controller, string $name) {
    expect((new ResourceVerbInspector)(objectDescription($controller)))
        ->toBe("Expecting {$name} to be named for a resource action, but its name starts with none of Index, Show, Create, Store, Edit, Update or Destroy. Name it for what the action does to a resource, as StoreOrderShipmentController names shipping an order.");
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
        ->and($inspector(objectDescription(StoreOrderShipmentController::class)))->toContain('starts with none of Index or Approve.');
});

it('names a single verb without a list', function () {
    expect((new ResourceVerbInspector(['store']))(objectDescription(SubmitOrderController::class)))
        ->toContain('starts with none of Store.');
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
    expect(StoreOrderShipmentController::class)->toUseResourceVerbs()->ensureLazyExpectationIsVerified();
    expect(SubmitOrderController::class)->toUseResourceVerbs(['submit'])->ensureLazyExpectationIsVerified();

    expect(fn () => expect(SubmitOrderController::class)->toUseResourceVerbs()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'Expecting SubmitOrderController to be named for a resource action');
});
