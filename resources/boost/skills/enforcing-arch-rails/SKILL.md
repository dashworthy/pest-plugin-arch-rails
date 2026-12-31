---
name: enforcing-arch-rails
description: Use when adding or changing a queued job, notification, mailable, Eloquent model, form request, controller, API resource, query or raw SQL, permission, module directory, or an arch test that demands test coverage, in a project that has dashworthy/pest-plugin-arch-rails installed. The package ships eighteen Pest expectations that enforce dispatch, table-naming, mass-assignment, channel, mail-template, authorization, form-request, validation-exception placement, resource-action naming, API-resource, resource-shaping, SQL-placement, directory and test-coverage conventions; this skill says which verb covers which case, how to read a failure, and how to scope or exempt a class.
description: Use when adding or changing a queued job, notification, mailable, Eloquent model, form request, controller, API resource, query or raw SQL, permission, module directory, or an arch test that demands test coverage, in a project that has dashworthy/pest-plugin-arch-rails installed. The package ships eighteen Pest expectations that enforce dispatch, table-naming, mass-assignment, channel, mail-template, authorization, form-request, closure-rule, resource-action naming, API-resource, resource-shaping, SQL-placement, directory and test-coverage conventions; this skill says which verb covers which case, how to read a failure, and how to scope or exempt a class.
description: Use when adding or changing a queued job, notification, mailable, Eloquent model, form request, validation rule, after-validator, controller, API resource, query or raw SQL, permission, module directory, or an arch test that demands test coverage, in a project that has dashworthy/pest-plugin-arch-rails installed. The package ships eighteen Pest expectations that enforce dispatch, table-naming, mass-assignment, channel, mail-template, authorization, form-request, resource-action naming, API-resource, resource-shaping, stateless-validation, SQL-placement, directory and test-coverage conventions; this skill says which verb covers which case, how to read a failure, and how to scope or exempt a class.
description: Use when adding or changing a queued job, notification, mailable, Eloquent model, form request, controller, API resource, query or raw SQL, permission, module directory, or an arch test that demands test coverage, in a project that has dashworthy/pest-plugin-arch-rails installed. The package ships eighteen Pest expectations that enforce dispatch, table-naming, mass-assignment, stored-key, channel, mail-template, authorization, form-request, resource-action naming, API-resource, resource-shaping, SQL-placement, directory and test-coverage conventions; this skill says which verb covers which case, how to read a failure, and how to scope or exempt a class.
description: Use when adding or changing a queued job, notification, mailable, Eloquent model, form request, controller, API resource, query or raw SQL, action that writes a row, permission, module directory, or an arch test that demands test coverage, in a project that has dashworthy/pest-plugin-arch-rails installed. The package ships eighteen Pest expectations that enforce dispatch, table-naming, mass-assignment, channel, mail-template, authorization, form-request, resource-action naming, API-resource, resource-shaping, SQL-placement, row-locking, directory and test-coverage conventions; this skill says which verb covers which case, how to read a failure, and how to scope or exempt a class.
---

# Enforcing architecture rules with pest-plugin-arch-rails

This project has `dashworthy/pest-plugin-arch-rails` installed. It registers
eighteen expectations onto Pest's architecture plugin. They compose with any
`arch()` chain; there is no separate DSL. `toMatchGateAbilities()` is the
exception: its subject is the list of permission names, not a selection of
classes.

## Pick the verb

| You are writing | Assert |
|---|---|
| a job, listener, notification or mailable that should not run inline | `toBeQueued()` |
| something dispatched inside a database transaction | `toBeQueuedAfterCommit()` |
| something deliberately kept synchronous | `toBeSync()` |
| a notification | `toDeclareNotificationChannels()` |
| a mailable | `toUseMarkdownMailTemplates()` |
| an Eloquent model | `toMatchTableName()` and `toGuardMassAssignment()` |
| a migration or model column that names a related row, such as `reported_by_name` | `toStoreKeysNotCopies()` |
| a form request | `toAuthorizeWithGate()` |
| a form request's rules, or a trait or helper that builds them | `toBuildNoClosureRules()` |
| a controller | `toUseFormRequests()` |
| an action, precondition, model, data object, concern, enum or package class that refuses | `toThrowNoValidationExceptions()` |
| a controller's name or its public actions | `toUseResourceVerbs()` |
| an API controller | `toReturnJsonResources()` |
| an API resource | `toFetchNothing()` and `toWordNothing()` |
| a validation rule or an after-validator | `toFetchNothing()` |
| a query, raw SQL, a join or a union | `toWriteNoSql($allowedIn)` |
| an action that writes a model row | `toWriteOnlyLockedRows()` |
| a permission, or a new `Gate::allows()` check | `expect($permissionNames)->toMatchGateAbilities($directories)` |
| a permission checked with a model (`Gate::allows('x', $project)`) | `expect($permissionNames)->toMatchGateAbilities($directories, withArguments: true)` |
| a class in a module | `toUseApprovedDirectories($directories, beneath: $modules)` |
| a class in a module directory with a naming suffix | `toUseDirectorySuffixes($suffixes, beneath: $modules)` |
| a rule that every class in a layer has a test | `toHaveTests($map)` |

`toBeSync()` exists so a synchronous choice is asserted rather than merely
absent. Prefer it over silently excluding a class from `toBeQueued()`.

## Write the test

```php
arch('notifications are queued')
    ->expect('App\Domains')
    ->classes()
    ->extending(Illuminate\Notifications\Notification::class)
    ->toBeQueued();
```

Give each verb its own `arch()` call. Pest applies a selector such as
`->extending(...)` only to the first verb in a chain, so a second chained verb
runs against every class in the namespace and fails on the first non-match.

Scope with `->classes()`, `->extending(...)`, `->ignoring('Fully\Qualified\Name')`,
or by targeting a narrower namespace. Target a single class by passing its FQCN
to `expect()`.

## Before you exempt something

An `->ignoring(...)` records only that a class was skipped, never what it was
opted into. Where a positive verb exists, such as `toBeSync()` for a
deliberately synchronous class, assert that in a second rule instead, so the
decision is checked rather than merely tolerated. Never add
`@pest-arch-ignore-line`.

## Three behaviours to know

- **One violation per run.** These are arch expectations; `Blueprint` throws on
  the first failing class. Fix, rerun, repeat.
- **An empty layer passes.** A typo'd namespace turns a rule green. If that
  matters, assert the layer is non-empty in a separate test.
- **`@pest-arch-ignore-line` suppresses any of them**, and cannot be disabled.

## Approved directories are a decision, not a default

A `toUseApprovedDirectories()` rule lists the only directories a module may
have. Treat that list as the project's approved patterns:

1. Put a new class in the approved directory that fits it, and follow the
   classes already there. Where the list names a type for that directory,
   such as `'Grids' => AbstractGrid::class`, the class must extend or
   implement it. Where it names a closure, the class must pass it.
2. If none fits, stop. Ask the user to approve a new directory, name it, and
   say why no approved directory fits.
3. Only once they agree, add the name to the list in the same change that
   first uses it.

Never get past the rule by putting the class directly in the module, by
choosing an approved directory that does not fit or whose type the class
only pretends to be, by widening a directory's closure to let it through, or
by `->ignoring(...)` it.

Where a `toUseDirectorySuffixes()` rule names a directory's suffix, such as
`'Actions' => 'Action'`, end every new class in that directory with it, however
deeply it is nested. A class that fails it is misnamed or misplaced: rename it,
or move it to the directory for what it is.

## SQL has a home

A `toWriteNoSql()` rule names, in `allowedIn`, the only classes (and their
subclasses) that may write SQL, such as data grids, metrics and charts.
Everywhere else:

- Read through Eloquent models, relationships and the query builder's own
  methods (`where`, `whereHas`, `withCount`, `orderBy`, `lockForUpdate`).
- Do not use `selectRaw()`, `whereRaw()` and the other `*Raw()` and `*Sub()`
  methods, `DB::raw()`, `DB::table()`, `new Expression()`, a query `join()` or
  `union()`, or SQL text in a string.
- If a query truly needs SQL, put it in a class the rule allows. Do not add a
  new class to `allowedIn` without asking the user.

## Refusals are not ValidationExceptions

Under `toThrowNoValidationExceptions()`, business logic refuses with any
other exception, such as `OrderClosed`. Only a controller, form
request, after-validator or validation rule throws `ValidationException`:

```php
} catch (OrderClosed $refused) {
    throw ValidationException::withMessages(['order' => $refused->getMessage()]);
}
```

A failure names the method, the line and the call, such as *"check() line 22
calls ValidationException::withMessages()"*. Throw another exception there and
catch it at the boundary. Do not move the throw into a trait or helper
(traits are read too), and do not extend `ValidationException` to name the
refusal.
## Actions lock the rows they write

Under `toWriteOnlyLockedRows()`, an action re-reads every row it writes under
a lock, in the action itself, and writes to what it read:

```php
$story = $data->project->stories()->lockForUpdate()->findOrFail($data->story->id);
$story->update(['status' => StoryStatus::Draft]);
```

- Do not write to `$data->story`, or to a variable taken from it: that row was
  read before the transaction and another request can change it.
- Add `->lockForUpdate()` to a query that reads the row, before its
  `findOrFail()` or `first()`. `fresh()` reads without a lock; re-read instead.
- A lock in a precondition or the controller does not count.
- A row the action creates, and a builder write such as
  `->where(...)->update(...)`, pass. A private helper or trait method may take
  the locked row as a parameter.

A failure names the line and the row, such as *"handle() line 32 calls
update() on $data->story, which it did not read with lockForUpdate()"*. Fix
that write; do not move it into a helper or a trait to hide it (they are
read too, through the calls the class makes).

## Resources shape, the controller loads, the frontend words

A resource receives loaded data and returns raw values.

- Under `toFetchNothing()`, load what the resource reads in the controller,
  eager-loading relations (`$order->load('lines')`, `withCount()`), and pass
  it in. Read relations as properties (`$this->lines`), never as calls
  (`$this->lines()`), and call no model statics, `::query()`, `DB` or
  `load*()`.
- Under `toWordNothing()`, return names, ids, counts, seconds, ISO 8601 times
  (`->toIso8601String()`) and enum values. Write sentences, plurals, labels and
  date formats in the frontend. An enum's `->label()` and `->tone()` pass
  unless the rule says `allowEnumLabels: false`.

A failure names the method, the line and the call, such as
*"toArray() calls ->versions(), a relationship of Spec, on line 35"*. Fix that
line; do not move the code into a trait or helper to hide it (traits are read
too, and a helper that queries is still a query the controller should run).

## Rules and after-validators read what they are given

Under `toFetchNothing()`, a validation rule or an after-validator reads only
the values passed into it. A check that must hold when the write runs belongs
in a precondition of the write's action, which reads under the action's lock;
a check in the request runs before that lock. Move the check there, or pass
the loaded value in from the form request. A query builder passed in
(`$this->gridViews->count()`) still queries, so pass the loaded count or
collection instead.

## Test coverage with `toHaveTests()`

```php
arch('every domain class has a mirrored test')
    ->expect('App\Domains')
    ->toHaveTests([
        app_path('Domains') => base_path('tests/Unit/Domains'),
    ]);
```

| Parameter | Meaning |
|---|---|
| `$map` | `source directory => test directory`, or `=> [several]`. Any one candidate satisfies the class. Longest matching source root wins. |
| `$suffix` | Appended to the source basename to form the test basename. Default `'Test'`. |
| `$skip` | Kinds needing no test: `'abstract'`, `'interface'`, `'trait'`, `'enum'`. `null` means all four. |
| `$exempt` | FQCNs whose **descendants and implementors** are exempt. Naming a class here does not exempt that class itself. |

When it fails, the message names the exact path to create:

```
Expecting a test for this class, but it has no corresponding test. Create
tests/Unit/Domains/Users/CreateUserActionTest.php. ...
```

**The fix is to create the test at that path.** Do not add the class to
`$exempt` to silence it. The other message, *"it is not under any mapped
source root"*, is about the `arch()` test, not the class: widen the map, or
narrow the layer with `->ignoring(...)`.

## What the verbs cannot see

- A `via()` that returns a variable or computed list is trusted: its value is
  not known until it runs.
- An ability held in a variable is invisible to the gate verbs (constants and
  enum `->value` are read). Pass it to `toMatchGateAbilities()` as
  `$alsoChecked` rather than deleting the permission.
- A check with a model argument (`->can('update', $post)`) is a policy check
  and is left out of permission matching, unless `withArguments: true` asks
  for it.
- Validation inside a closure within a controller action is not read by
  `toUseFormRequests()`.
- `toFetchNothing()` cannot see a model method that queries inside, a
  relation read as a property before it is loaded, or a helper class that
  queries. Pair it with a runtime guard such as `Model::preventLazyLoading()`
  or a `DB::listen()` check while the resource resolves in tests.
- `toThrowNoValidationExceptions()` reads `->validate()` only on a validator
  it can see made in the same method; one on an injected or passed-in object
  is not read.
  relation read as a property before it is loaded, a helper class that
  queries, or a query another class's method returns. Pair it with a runtime
  guard such as `Model::preventLazyLoading()` or a `DB::listen()` check while
  the class runs in tests.
- `toWriteNoSql()` reads only upper-case SQL text in strings, and does not read
  enums unless a rule selects them.
- `toStoreKeysNotCopies()` reads the live schema, so it needs a test that
  boots the app and migrates the test database; without one it fails and says
  so. It sees a relation only through a declared `BelongsTo` return type, and
  does not read inside JSON columns. Fix a failure by storing the key and
  reading the name through the relation, not by renaming the column.
- `toWriteOnlyLockedRows()` does not recognise `->lock()`, and cannot follow a
  row returned by a function or another class's method; such a write is not
  checked.
- Configuration mistakes in a rule (a `**` wildcard, an empty suffix, an
  unknown `$skip` kind, a directory type that does not exist) throw when the
  rule is built. Fix the rule; do not wrap it.

Each area's full behaviour is in the package's `docs/` directory.
