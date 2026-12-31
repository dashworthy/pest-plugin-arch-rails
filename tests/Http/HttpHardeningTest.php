<?php

use Dashworthy\PestPluginArchRails\Http\GateAbilities;
use Dashworthy\PestPluginArchRails\Http\GateAbilityInspector;
use Dashworthy\PestPluginArchRails\Http\GateAuthorizationInspector;
use Dashworthy\PestPluginArchRails\Http\ResourceFetchInspector;
use Dashworthy\PestPluginArchRails\Http\ResourceWordingInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\DynamicQueries;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\AliasedGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\AndCombinedRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\ApostropheAbilityRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\AuthorizeThenTrueRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\BypassedWithOrTrueRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\CommentedOutGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\DeniesGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\DottedAbilityRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\DoubleQuotedGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\EarlyReturnTrueRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\FullyQualifiedGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\InspectAllowedRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\LookalikeGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\MultilineGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\ReturnsTrueAfterGateRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\TraitAuthorizedRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Requests\UserCanRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\OrderResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\RawOrderResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\ShapingRequest;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\UntypedReceiverResource;
use PHPUnit\Framework\ExpectationFailedException;

function hardeningAbilities(): array
{
    return [dirname(__DIR__).'/Fixtures/Abilities'];
}

it('passes a request that calls Gate through its fully qualified name', function () {
    expect((new GateAuthorizationInspector)(objectDescription(FullyQualifiedGateRequest::class)))->toBeNull();
});

it('passes a request that quotes its ability with double quotes', function () {
    $inspect = new GateAuthorizationInspector(fn (string $request): string => 'widgets_store');

    expect($inspect(objectDescription(DoubleQuotedGateRequest::class)))->toBeNull();
});

it('passes a request that calls Gate through an aliased import', function () {
    expect((new GateAuthorizationInspector)(objectDescription(AliasedGateRequest::class)))->toBeNull();
});

it('passes a request whose Gate call has a comment before the ability', function () {
    expect((new GateAuthorizationInspector)(objectDescription(MultilineGateRequest::class)))->toBeNull();
});

it('passes a request whose authorize() comes from a trait', function () {
    expect((new GateAuthorizationInspector)(objectDescription(TraitAuthorizedRequest::class)))->toBeNull();
});

it('passes an ability containing dots and colons', function () {
    $inspect = new GateAuthorizationInspector(fn (string $request): string => 'admin:widgets.store');

    expect($inspect(objectDescription(DottedAbilityRequest::class)))->toBeNull();
});

it('reads an ability containing an apostrophe in full', function () {
    $inspect = new GateAuthorizationInspector(fn (string $request): string => "widget's_store");

    expect($inspect(objectDescription(ApostropheAbilityRequest::class)))->toBeNull();
});

it('reports a request whose Gate check is bypassed with || true', function () {
    expect((new GateAuthorizationInspector)(objectDescription(BypassedWithOrTrueRequest::class)))->not->toBeNull();
});

it('reports a request that discards its Gate check and returns true', function () {
    expect((new GateAuthorizationInspector)(objectDescription(ReturnsTrueAfterGateRequest::class)))->not->toBeNull();
});

it('reports a request that calls allows() on a class that only ends in Gate', function () {
    expect((new GateAuthorizationInspector)(objectDescription(LookalikeGateRequest::class)))
        ->toContain('authorize() does not decide what it returns with a gate check');
});

it('does not read a commented-out Gate call as a check', function () {
    expect((new GateAuthorizationInspector)(objectDescription(CommentedOutGateRequest::class)))
        ->toContain('authorize() does not decide what it returns with a gate check');
});

it('reads a negated Gate::denies()', function () {
    expect((new GateAuthorizationInspector)(objectDescription(DeniesGateRequest::class)))->toBeNull();
});

it('passes a request that guards with Gate::authorize() and then returns true', function () {
    expect((new GateAuthorizationInspector(fn (string $request): string => 'widgets_store'))(objectDescription(AuthorizeThenTrueRequest::class)))->toBeNull();
});

it('passes a request that joins its check with &&', function () {
    expect((new GateAuthorizationInspector)(objectDescription(AndCombinedRequest::class)))->toBeNull();
});

it('passes a request that checks $this->user()->can()', function () {
    expect((new GateAuthorizationInspector(fn (string $request): string => 'widgets_store'))(objectDescription(UserCanRequest::class)))->toBeNull();
});

it('passes a request that returns Gate::inspect()->allowed()', function () {
    expect((new GateAuthorizationInspector)(objectDescription(InspectAllowedRequest::class)))->toBeNull();
});

it('reports a request with an early return true that skips the check', function () {
    expect((new GateAuthorizationInspector)(objectDescription(EarlyReturnTrueRequest::class)))->not->toBeNull();
});

it('reads every supported check form and ignores comments and lookalikes', function () {
    expect(GateAbilities::inDirectories([dirname(__DIR__).'/Fixtures/AbilityForms']))->toEqualCanonicalizing([
        'denies_ability', 'check_ability', 'authorize_ability', 'inspect_ability', 'any_one', 'any_two', 'none_ability',
        'fqcn_ability', 'user_can', 'user_cannot', 'auth_user_can', 'this_user_can', 'middleware_ability', 'route_can',
        'blade_can', 'blade_cannot', 'blade_any_one', 'blade_any_two', 'blade_gate',
    ]);
});

it('reports an empty expected ability rather than accepting it', function () {
    $inspect = new GateAuthorizationInspector(fn (string $request): string => '');

    expect($inspect(objectDescription(DoubleQuotedGateRequest::class)))->toContain("check the '' permission");
});

it('reads abilities with dots and colons from nested directories', function () {
    $inspect = new GateAbilityInspector(hardeningAbilities());

    expect($inspect(['posts.update', 'admin:read', 'vendored_ability']))->toBe([]);
});

it('scans a vendored directory but skips a vendor directory and non-php files', function () {
    $inspect = new GateAbilityInspector(hardeningAbilities());

    expect($inspect(['posts.update', 'admin:read']))->toBe([
        "The code checks the ability 'vendored_ability', but no such permission exists, so it can never be granted. Add the permission, or fix the ability name.",
    ]);
});

it('passes an empty permission list against a directory with no checks', function () {
    $inspect = new GateAbilityInspector([dirname(__DIR__).'/Fixtures/Abilities/vendor']);

    expect($inspect([]))->toBe([]);
});

it('reports an unused duplicated permission once', function () {
    $inspect = new GateAbilityInspector(hardeningAbilities());

    expect($inspect(['posts.update', 'admin:read', 'vendored_ability', 'ghost', 'ghost']))->toHaveCount(1);
});

it('fails the expectation with a readable message for a directory that does not exist', function () {
    expect(fn () => expect(['posts.update'])->toMatchGateAbilities([dirname(__DIR__).'/Fixtures/Requests/Missing']))
        ->toThrow(ExpectationFailedException::class);
});

it('does not let alsoChecked hide an ability no permission backs', function () {
    $inspect = new GateAbilityInspector(hardeningAbilities(), ['vendored_ability']);

    expect($inspect(['posts.update', 'admin:read']))->toHaveCount(1);
});

it('reports ::query() on a dynamic class in a resource', function () {
    expect((new ResourceFetchInspector)(objectDescription(DynamicQueries::class)))->toContain('calls $class::query()');
});

it('passes a resource that guards against queries with DB::listen in a trait', function () {
    expect((new ResourceFetchInspector)->findings(objectDescription(OrderResource::class)))->toBe([]);
});

it('counts a relation-named call on an untyped variable as a relationship call', function () {
    expect((new ResourceFetchInspector)(objectDescription(UntypedReceiverResource::class)))
        ->toContain('calls ->lines(), a relationship of Order,');
});

it('does not word an exception message, a lookup key or a comparison', function () {
    expect((new ResourceWordingInspector)->findings(objectDescription(RawOrderResource::class)))->toBe([]);
});

it('passes a resource with no wording and no fetching at all', function () {
    expect((new ResourceWordingInspector)->findings(objectDescription(ShapingRequest::class)))->toBe([])
        ->and((new ResourceFetchInspector)->findings(objectDescription(ShapingRequest::class)))->toBe([]);
});
