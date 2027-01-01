# Http

Form requests, controllers, API resources and permissions.

## Form requests authorize through a gate

```php
use Illuminate\Foundation\Http\FormRequest;

arch('every form request authorizes through a gate')
    ->expect('App')
    ->classes()
    ->extending(FormRequest::class)
    ->toAuthorizeWithGate();
```

`toAuthorizeWithGate()` passes when the value `authorize()` returns depends on a
gate check. Every `return` must be one of:

- a check, such as `Gate::allows(...)`, `Gate::forUser($user)->allows(...)` or
  `$this->user()->can(...)`, or `->allowed()` on `Gate::inspect(...)`;
- `false`, since refusing never grants access;
- an `&&` with a deciding side, or an `||` or ternary whose sides all decide.

Negation is tracked, so `! (Gate::allows('x') && $other)`, which grants access
whenever `$other` is false, is reported. Instead of returning a check,
`authorize()` may call `Gate::authorize('...')`, which throws when denied, as a
statement before any `return`. `Gate::allows('x') || true`, a check whose
result is thrown away, or an early `return true` before the guard is reported.
Returns inside closures and anonymous classes are not `authorize()`'s returns.

The ability may be a string, a class constant (`self::ABILITY`) or an enum's
`->value`. Pass a closure to also pin *which* ability: it receives the
request's class name and returns the ability it should check, or `null` to
accept any. When a closure is given and the ability cannot be read from source,
the request is reported.

```php
use Illuminate\Support\Str;

// StoreWidgetRequest must check 'widgets_store'.
$ability = function (string $request): ?string {
    if (! preg_match('/^(Index|Show|Store|Update|Destroy)(\w+)Request$/', class_basename($request), $parts)) {
        return null;
    }

    return Str::snake(Str::plural($parts[2])).'_'.strtolower($parts[1]);
};

arch('every form request checks the ability its name implies')
    ->expect('App\Http\Requests')
    ->classes()
    ->extending(FormRequest::class)
    ->toAuthorizeWithGate($ability);
```

## Controllers validate through form requests

```php
arch('every controller validates through a form request')
    ->expect('App\Http\Controllers')
    ->toUseFormRequests();
```

`toUseFormRequests()` checks every public action on a controller, including
`__invoke()` and actions that come from a trait. An action fails when it:

- takes a plain `Illuminate\Http\Request` (a form request, or any other
  subclass, is fine), or
- validates in its own body with `$request->validate()`, `$this->validate()`,
  `request()->validate()`, `validateWithBag()`, `Validator::make()` or
  `validator()`.

An action that takes no request at all, such as `show(Widget $widget)`, passes.
Static methods, constructors and other magic methods, abstract classes, and
methods inherited from `Illuminate\Routing\Controller` are not checked.
Validation inside a closure within an action is not read.

## Only the HTTP boundary throws ValidationException

```php
arch('actions refuse with their own exceptions')
    ->expect('App\Actions')
    ->toThrowNoValidationExceptions();
```

`Illuminate\Validation\ValidationException` is HTTP's: it names form fields.
A controller, form request, after-validator or validation rule may throw it.
Business logic (actions, preconditions, models, data objects, concerns, enums,
package source) refuses with any other exception, and the controller or form
request turns that refusal into a field's error:

```php
// the action
throw new OrderClosed('The order is closed.');

// the controller
} catch (OrderClosed $refused) {
    throw ValidationException::withMessages(['order' => $refused->getMessage()]);
}
```

`toThrowNoValidationExceptions()` reads every method, with the closures inside
it, and every trait the class uses, and fails when the class:

- creates one with `new ValidationException(...)`, or calls any static method
  on it, such as `ValidationException::withMessages()`;
- passes it to `throw_if()` or `throw_unless()` as `ValidationException::class`
  or as a class-string;
- rethrows a caught `ValidationException`, or a parameter typed as one;
- calls a validator's `validate()` or `validateWithBag()`:
  `Validator::validate()`, `Validator::make(...)->validate()`,
  `validator(...)->validate()`, or `->validate()` on a variable the same method
  assigned from `Validator::make()` or `validator()`;
- extends `ValidationException`, directly or through a parent.

A subclass of `ValidationException` counts as one. Catching one
(`catch (ValidationException $e)`), checking for one with `instanceof`, naming
it in a list such as `dontReport()`, and calling `->fails()` on a validator
pass. A `->validate()` on any other receiver, such as an injected object, is
not read: the rule cannot tell it from a method that does not throw.

Names resolve through imports and aliases, so
`use Illuminate\Validation\ValidationException as Refusal` is still read.

The rule reports the first finding, by line, and points the arch failure at
it. A finding in a trait names the trait and its line, and points at the
class. Give each layer its own `arch()` call. The rule reads classes, traits
and enums alike, so select a layer of concerns or enums by its namespace,
without `->classes()`, which would leave out traits and enums:

```php
arch('concerns refuse with their own exceptions')
    ->expect('App\Domains\*\*\Concerns')
    ->toThrowNoValidationExceptions();
## Form requests build no closure rules

```php
arch('every form request builds no closure rules')
    ->expect('App\Http\Requests')
    ->classes()
    ->extending(FormRequest::class)
    ->toBuildNoClosureRules();
```

`toBuildNoClosureRules()` keeps every check Laravel's own rules do not make in a
named class that is tested on its own: a rule class, or an after-validator that
`after()` returns. A request fails when it builds:

- a closure written as `function () {}`,
- a first-class callable, such as `$this->inStock(...)`,
- a reference to `Closure`, such as a closure rule's `Closure $fail`,
- an arrow function placed straight in an array, such as
  `['required', fn ($attribute, $value, $fail) => ...]`,
- an arrow function that builds a rule, such as
  `$inTeam = fn (string $table) => Rule::exists($table)->where('team_id', $team->id)`, or
- an arrow function handed to a rule, such as
  `Rule::exists('orders')->where(fn ($query) => ...)`,
  `new Unique('orders')->where(fn ($query) => ...)` or
  `Rule::forEach(fn ($value) => [...])`.

A rule is a call to `Illuminate\Validation\Rule`, or a `new` object from
`Illuminate\Validation\Rules`. Give the rule values rather than a callback:
`Rule::exists('orders')->where('team_id', $team->id)`, or `Rule::in()` over the
ids a query returns. An arrow function nested inside one that is handed to a rule
is not reported again. An arrow function that builds no rule passes, such as an
`array_map()` callback over the input, even inside a rule's arguments.

The rule reads more than the request's own file:

- every trait the request uses, and the traits those traits use;
- every parent class up to, but not including, `FormRequest`, and their traits;
- every project class that `rules()` calls a static method on, such as
  `StockRules::rules()`, or creates with `new`, following the methods those
  call in turn. A static method is read alone; a class created with `new` is
  read whole, since its methods are called later.

It does not read a rule class (one that implements `ValidationRule`, `Rule` or
`InvokableRule`), an after-validator or any other invokable class, a class
under `vendor/`, or a class reached only from a method other than `rules()`,
such as `after()` or `toData()`. A closure in one of those is not in the
request's rules. Calls on a variable other than `$this` are not followed,
since the class they reach is not known.

The failure names the request and where the closure is:

```text
Expecting App\Http\Requests\StoreOrderRequest to build no closure rules, but BuildsReferenceRules (a trait it uses) line 14 builds a closure. Make it a rule class or an after-validator.
```

It points at the closure's line when the closure is in the request's own file,
and at the request's declaration otherwise. A trait that builds rules for
something other than a form request can be checked on its own:

```php
arch('the grid view limits build no closure rules')
    ->expect(LimitsGridViews::class)
    ->toBuildNoClosureRules();
```

## Controllers are resource controllers

```php
arch('every controller is a resource controller')
    ->expect('App\Http\Controllers')
    ->toUseResourceVerbs();
```

`toUseResourceVerbs()` keeps every controller to the seven resource actions:
index, show, create, store, edit, update and destroy. One controller holds a
resource's actions. An action that does something else, such as submitting or
approving, becomes a resource of its own: submitting an order for review stores
a review, so it is `OrderReviewController::store()`, not
`SubmitOrderController`.

- Every public action must be named for a verb: a resource controller's
  `index()` to `destroy()` pass, and a public `approve()` beside them fails.
- An invokable controller fails, whatever its name. When its name starts with a
  verb, the failure names the action to move it to:
  `StoreOrderShipmentController` is told to move `__invoke()` to
  `OrderShipmentController::store()`.

Pass your own list to allow other verbs. Case does not matter:

```php
    ->toUseResourceVerbs(['index', 'show', 'store', 'update', 'destroy']);
```

An empty list, or a verb that is not one word of letters, throws when the rule
is built. Abstract classes, private and protected methods, and methods
inherited from `Illuminate\Routing\Controller` are not checked.

## API controllers return resources

```php
arch('every API controller returns a resource')
    ->expect('App\Http\Controllers\Api')
    ->toReturnJsonResources();
```

`toReturnJsonResources()` checks the declared return type of every public
action. It must be a `JsonResource` subclass: your own resource, a
`ResourceCollection`, or the `AnonymousResourceCollection` that
`Resource::collection()` builds. PHP enforces the return type, so an action that
passes cannot return a raw array, a model or a `JsonResponse`.

- A nullable resource (`?WidgetResource`) passes. In a union, every other
  member must be a resource.
- An action with no return type fails.
- Your resource classes are recognised even where the framework is not
  installed: their parents are read from source through Composer.

## Resources, rules and after-validators fetch nothing

```php
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Resources\Json\JsonResource;

arch('every API resource only shapes what it was given')
    ->expect('App')
    ->classes()
    ->extending(JsonResource::class)
    ->toFetchNothing();

arch('every validation rule reads only what it was given')
    ->expect('App')
    ->classes()
    ->implementing(ValidationRule::class)
    ->toFetchNothing();

arch('every after-validator reads only what it was given')
    ->expect([
        'App\Domains\Orders\AfterValidators',
        'App\Domains\Billing\AfterValidators',
    ])
    ->classes()
    ->toFetchNothing();
```

A resource shapes data its caller already loaded. A validation rule and an
after-validator (the invokable classes a form request's `after()` returns)
read no stored state either: a check that has to hold when a write runs reads
under the write's lock, in a precondition of the write's action. A check in
the request runs before that lock, so another request can change the row in
between.

An after-validator has no base type to select it by, and Pest's arch has no
suffix selector, so list the namespaces that hold them. A second `arch()` call
on the same namespaces with `->toHaveSuffix('AfterValidator')` keeps anything
else out of them. Select a rule written to the older contracts with
`->implementing(Rule::class)` or `->implementing(InvokableRule::class)`.

`toFetchNothing()` reads every method, with the closures inside it, and every
trait the class uses, and fails when the class:

- calls a static method on a model (`Order::find()`, `Order::where()`, even
  `Order::statuses()`), or `::query()` on any class;
- calls the `DB` facade for anything but a call that never queries, such as
  `DB::listen()` (the list is in [Queries](queries.md));
- calls `load()`, `loadMissing()`, `loadCount()`, `loadMorph()`, the other
  `load*()` aggregates, `newQuery()`, `newModelQuery()`, `getQuery()`,
  `toBase()`, `fresh()` or `refresh()`, on any receiver;
- calls a relationship method with no arguments, such as
  `$this->lines()` or `$order->user()`, whether or not `->count()`,
  `->exists()` or another terminal call follows: the call itself builds a
  query;
- calls any method on a query it was given: a property or method parameter
  whose declared type is a query builder (`Illuminate\Database\Eloquent\Builder`,
  `Illuminate\Database\Query\Builder` or a relation), such as
  `$this->gridViews->count()`, or on a `clone` of one.

A relationship method is a public method of a model whose declared return type
extends `Illuminate\Database\Eloquent\Relations\Relation`, and which
`Model` itself does not have. The models searched are those the class's file
imports, its `@mixin` tag names, and its typed properties and parameters
(closures' included) declare. A call on a parameter or property typed as
something other than a model, such as `$request->user()` or
`$this->request->user()`, or on `request()` or `auth()`, is not a
relationship call. A closure's parameter typed as a query builder, as in
`->where(fn (Builder $query) => $query->where(...))`, is part of a query the
class already started, and is not reported again.

Reading a loaded relation as a property (`$this->lines->count()`), counting a
collection passed in (`$this->skus->count()`), calling a model method that
does not query (`$order->shipped()`), and building a nested resource pass.

The fix the failure gives depends on the class:

- A class extending `JsonResource`: load the data in the controller instead,
  eager-loading the relations the resource reads, and pass it in.
- A class implementing `ValidationRule`, or the older `Rule` or
  `InvokableRule`: move the check into a precondition of the write's action,
  which reads under the action's lock. A check in the request runs before that
  lock, so another request can change the row in between.
- Any other class, such as an after-validator: move a check that must hold
  when a write runs into a precondition of the write's action. Otherwise pass
  in the data it reads, loaded by its caller.

### What static analysis cannot see

- A model method that queries inside, such as `$spec->approvedVersionNumber()`
  running `$this->versions()->max('number')`.
- A relation read as a property before it is loaded, which lazy-loads.
- A helper class that queries (`Figures::for($project)`), and a relationship
  method with no declared return type.
- A query another class's method returns (`$form->gridViews()->count()`), and
  a query held in a property or parameter with no declared type.

Pair the rule with a runtime guard for those. One way is a trait on each
resource that fails a test when a query runs while it resolves:

```php
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

trait ShapesWithoutQueries
{
    public function resolve($request = null): array
    {
        if (! app()->runningUnitTests()) {
            return parent::resolve($request);
        }

        $shaping = true;

        DB::listen(function (QueryExecuted $query) use (&$shaping): void {
            if ($shaping) {
                throw new LogicException(static::class." ran a query while shaping: {$query->sql}");
            }
        });

        try {
            return parent::resolve($request);
        } finally {
            $shaping = false;
        }
    }
}
```

`Model::preventLazyLoading()` in tests catches the unloaded relation property
too.

## API resources word nothing

```php
arch('every API resource returns raw data')
    ->expect('App')
    ->classes()
    ->extending(JsonResource::class)
    ->toWordNothing();
```

A resource returns raw data: names (or null), ids, counts, seconds, ISO 8601
times and enum values. The frontend writes the words, so they can be
translated, pluralised and restyled in one place. `toWordNothing()` reads the
whole class, its traits included, and fails when it:

- joins text with `.` or `.=`, or interpolates it (`"{$count} orders"`),
  where the literal text has a space or an upper-case letter;
- holds a string literal with a space or an upper-case letter, such as
  `'Not shipped yet'` or `'Pending'`, in a method, a constant or a property
  default;
- calls `sprintf()`, `vsprintf()`, `number_format()`, `ucfirst()`,
  `lcfirst()`, `ucwords()`, `__()`, `trans()` or `trans_choice()`, or
  `implode()` or `join()` with a literal glue;
- calls `->join()` or `->implode()` with a glue that has a space, such as a
  collection's `->join(', ')`;
- calls `Str::plural()`, `pluralStudly()`, `singular()`, `title()`,
  `headline()`, `of()`, `ucfirst()`, `lcfirst()` or `apa()`, or any
  `Illuminate\Support\Number` method;
- formats a date for people: `->format()`, `->translatedFormat()`,
  `->isoFormat()`, `->diffForHumans()`, `->toFormattedDateString()`,
  `->toFormattedDayDateString()` or `->toDayDateTimeString()`.
  `->toIso8601String()` and the other machine formats pass.

A snake_case or kebab-case token such as `'in_review'` is data, and so is a
key built as `$stage->id.':'.$visit`. Nothing counts in an array key or
lookup, a comparison (`=== 'Pending'`), a `match` or `switch` condition, an
attribute or a thrown exception, and text passed straight to a call that does
not word it (`->getAttribute('Created At')`, `DB::raw('... as total')`) is that
call's business.

An enum's `->label()` and `->tone()` are words the enum keeps in one place, so
they pass by default. Pass `allowEnumLabels: false` to count them too:

```php
arch('API resources return enum values, not labels')
    ->expect('App\Http\Resources\Api')
    ->classes()
    ->extending(JsonResource::class)
    ->toWordNothing(allowEnumLabels: false);
```

## Every permission is checked, and every check names a permission

```php
use App\Models\Permission;

test('permissions and gate checks agree', function () {
    expect(Permission::pluck('name')->all())
        ->toMatchGateAbilities([app_path()], alsoChecked: ['viewPulse']);
});
```

`toMatchGateAbilities()` reads the ability checks in the PHP files beneath the
directories, outside any `vendor` directory:

- `Gate::allows`, `denies`, `check`, `authorize`, `inspect`, `any` and `none`,
  also through `Gate::forUser($user)`;
- `->can()`, `->cannot()`, `->cant()` and `->canAny()` on any object;
- `$this->authorize()` and `$this->authorizeForUser()` in controllers;
- `'can:...'` middleware strings, `Route::can('...')` on a route group, and the
  `#[Authorize('...')]` attribute or `Authorize::using('...')`;
- in Blade views, `@can`, `@cannot`, `@canany`, `@elsecan`, `@elsecanany` and
  `@elsecannot`.

It fails for a permission nothing checks (dead weight) and for a checked
ability no permission backs (it can never be granted), listing every mismatch
at once. Comments, including Blade `{{-- --}}` comments, never count.

A check that passes a model or other argument after the ability, such as
`->can('update', $post)`, `@can('view', $post)` or `'can:update,post'`, is a
policy check, not a permission. It is left out of permission matching by
default.

An app whose permissions are abilities that take a model, such as a project
whose members' roles grant them, passes `withArguments: true`. Checks that pass
a model then count too, so each of those abilities must be checked somewhere
and backed by a permission, like any other:

```php
test('project permissions and gate checks agree', function () {
    expect(array_column(ProjectPermission::cases(), 'value'))
        ->toMatchGateAbilities([app_path()], withArguments: true);
});
```

Pass abilities the source cannot show, such as names built at runtime or
checked by a package, as `$alsoChecked`.

## Edges

- Checks are read from the parsed code, so aliased imports (`use Gate as G`),
  the fully qualified facade and the global `Gate` alias all resolve, while a
  class that merely ends in `Gate` does not count.
- Class constants and enum `->value` abilities are resolved by reflection. An
  ability held in a variable, or a double-quoted string with interpolation,
  cannot be read. Pass it to `toMatchGateAbilities()` as `$alsoChecked`.
- A PHP file is parsed as written, so a plain-PHP view that starts with HTML is
  read too. Files mentioning none of `gate`, `can` or `authorize` are skipped
  without parsing.
- A permission listed twice is reported once. A directory that does not exist
  fails the expectation with a readable message.
- `toFetchNothing()`, `toWordNothing()` and `toThrowNoValidationExceptions()`
  list every violation internally and report the first, by line, pointing the
  arch failure at it. A violation in a trait names the trait and its line, and
  points at the class.
- `toWordNothing()` cannot tell words from data that happens to contain a
  space or a capital, such as a literal passed to a closure that is not a call
  argument. Move such a value into a constant on another class, or pass it in.
