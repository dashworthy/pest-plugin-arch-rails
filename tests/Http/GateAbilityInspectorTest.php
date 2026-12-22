<?php

use Dashworthy\PestPluginArchRails\Http\GateAbilityInspector;

function gateFixtures(): array
{
    return [dirname(__DIR__).'/Fixtures/Gate'];
}

it('passes when every permission is checked and every check names a permission', function () {
    $inspect = new GateAbilityInspector(gateFixtures());

    expect($inspect(['widgets_index', 'widgets_show', 'gadgets_index']))->toBe([]);
});

it('reports a permission nothing checks', function () {
    $inspect = new GateAbilityInspector(gateFixtures());

    expect($inspect(['widgets_index', 'widgets_show', 'gadgets_index', 'widgets_destroy']))->toBe([
        "Permission 'widgets_destroy' exists, but nothing checks it. Check it where it is needed, or remove the permission.",
    ]);
});

it('reports a checked ability no permission backs', function () {
    $inspect = new GateAbilityInspector(gateFixtures());

    expect($inspect(['widgets_index', 'widgets_show']))->toBe([
        "The code checks the ability 'gadgets_index', but no such permission exists, so it can never be granted. Add the permission, or fix the ability name.",
    ]);
});

it('leaves the checks that pass a model out by default', function () {
    $inspect = new GateAbilityInspector(gateFixtures());

    expect($inspect(['widgets_index', 'widgets_show', 'gadgets_index', 'widgets_update']))->toBe([
        "Permission 'widgets_update' exists, but nothing checks it. Check it where it is needed, or remove the permission.",
    ]);
});

it('matches the checks that pass a model when asked to', function () {
    $inspect = new GateAbilityInspector(gateFixtures(), withArguments: true);

    expect($inspect(['widgets_index', 'widgets_show', 'gadgets_index', 'widgets_update', 'widgets_archive']))->toBe([])
        ->and($inspect(['widgets_index', 'widgets_show', 'gadgets_index', 'widgets_update']))->toBe([
            "The code checks the ability 'widgets_archive', but no such permission exists, so it can never be granted. Add the permission, or fix the ability name.",
        ]);
});

it('counts an ability checked at runtime as used', function () {
    $inspect = new GateAbilityInspector(gateFixtures(), ['widgets_export']);

    expect($inspect(['widgets_index', 'widgets_show', 'gadgets_index', 'widgets_export']))->toBe([]);
});
