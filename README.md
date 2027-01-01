![pest-plugin-arch-rails — Pest arch rules that keep Laravel code on the rails.](art/banner.svg)

# pest-plugin-arch-rails

Architecture rules for Laravel, written as Pest expectations. They plug straight
into `pest-plugin-arch`: no DSL, no selector grammar, no reporting layer of its
own. Every verb composes with the `arch()` chains you already write.

## Install

```bash
composer require --dev dashworthy/pest-plugin-arch-rails
```

The expectations register themselves through Composer's `autoload.files`. There
is nothing to publish and no service provider.

## Areas

The package is organised by area. Each lives in its own directory under `src/`,
registers its own verbs, and has its own page covering usage, configuration and
edge cases:

- [Messaging](docs/messaging.md): queued jobs, notifications and mailables
- [Models](docs/models.md): Eloquent table names, mass assignment and stored keys
- [Http](docs/http.md): form requests, controllers, API resources and permissions
- [Queries](docs/queries.md): where SQL may be written
- [Concurrency](docs/concurrency.md): row locks before writes in actions
- [Modules](docs/modules.md): directory and naming rules for modular (DDD) code
- [Coverage](docs/coverage.md): every class has a test at the mirrored path

## Verbs

| Area | Verb | Passes when |
|---|---|---|
| [Messaging](docs/messaging.md) | `toBeQueued()` | the class implements `ShouldQueue` (or `ShouldQueueAfterCommit`, which extends it) |
| [Messaging](docs/messaging.md) | `toBeQueuedAfterCommit()` | the class implements `ShouldQueueAfterCommit` specifically |
| [Messaging](docs/messaging.md) | `toBeSync()` | the class implements neither: dispatch is deliberately synchronous |
| [Messaging](docs/messaging.md) | `toDeclareNotificationChannels()` | `via()` exists and returns a non-empty channel list |
| [Messaging](docs/messaging.md) | `toUseMarkdownMailTemplates()` | `content()` names a markdown template rather than a plain view |
| [Models](docs/models.md) | `toMatchTableName()` | an Eloquent model resolves the table its class name implies |
| [Models](docs/models.md) | `toGuardMassAssignment()` | a model declares `$fillable` or `$guarded`, or relies on the fully guarded default |
| [Models](docs/models.md) | `toStoreKeysNotCopies($copied, $relatedPrefixes)` | (against the migrated test database) a model's table stores a key to a related row, never a copy of its `name` or `email` such as `reported_by_name` |
| [Http](docs/http.md) | `toAuthorizeWithGate($expectedAbility)` | what `authorize()` returns depends on a gate check, of the ability `$expectedAbility` derives from the class name when given |
| [Http](docs/http.md) | `toUseFormRequests()` | every public controller action takes a form request (or no request) and does not validate inline |
| [Http](docs/http.md) | `toBuildNoClosureRules()` | a form request, its traits and parents, and the classes `rules()` calls build no closure, first-class callable, `Closure` or arrow-function rule, build no rule in an arrow function, and hand no arrow function to a rule |
| [Http](docs/http.md) | `toReturnJsonResources()` | every public controller action declares a `JsonResource` subclass as its return type |
| [Http](docs/http.md) | `toThrowNoValidationExceptions()` | the class neither creates, throws nor extends `ValidationException`, and calls no validator's `validate()`: only the HTTP boundary refuses with one |
| [Http](docs/http.md) | `toUseResourceVerbs()` | every controller is a resource controller: each public action is one of `index`, `show`, `create`, `store`, `edit`, `update` and `destroy`, and no controller is invokable |
| [Http](docs/http.md) | `toFetchNothing()` | an API resource, validation rule or after-validator starts no query: no static model call, `::query()`, `DB` query, `load()`, relationship method call or call on a query builder it was given |
| [Http](docs/http.md) | `toWordNothing($allowEnumLabels)` | an API resource returns raw data: no concatenated or literal words, wording functions or human date formats (and, when `$allowEnumLabels` is false, no `->label()` or `->tone()`) |
| [Http](docs/http.md) | `toMatchGateAbilities($directories, $alsoChecked, $withArguments)` | (on a list of permission names) every permission is checked somewhere (a Gate call, `->can()`, `can:` middleware or `@can`), and every checked ability is a permission |
| [Queries](docs/queries.md) | `toWriteNoSql($allowedIn)` | the class writes no SQL (raw builder methods, query joins and unions, `DB` queries, `Expression`, SQL text), unless it is or extends one of `$allowedIn` |
| [Concurrency](docs/concurrency.md) | `toWriteOnlyLockedRows()` | every model row the class writes (`save`, `update`, `delete`, `increment`, a pivot `sync` or `attach` and the rest) is one it read in the same class under `lockForUpdate()` or `sharedLock()`, or created |
| [Modules](docs/modules.md) | `toUseApprovedDirectories($directories, $beneath)` | every class in a module sits in an approved directory, and is the type that directory names |
| [Modules](docs/modules.md) | `toUseDirectorySuffixes($suffixes, $beneath)` | a class in a module's directory, however deeply nested, ends in the suffix that directory calls for |
| [Coverage](docs/coverage.md) | `toHaveTests($map, $suffix, $skip, $exempt)` | every class under a mapped source directory has a test file at the mirrored position |

`toMatchGateAbilities()` is the odd one out: it is an ordinary expectation, not an
arch one. Its subject is the list of permission names rather than a selection of
classes, so it reports every mismatch in one run.

`src/Core` holds no verbs. It is the shared base the areas build on: `Rule`
turns an inspector (a class that returns a failure message, or null) into an arch
expectation whose message can name the offending value, and `LineFinder` points
the failure at a useful line. A `LocatingInspector` lists every `Finding` in a
class with its line, and `Rule::fromFindings()` points the failure at the
first.

## Example

Give each of this package's verbs its own `arch()` call. Pest applies a
selector such as `->classes()->extending(...)` only to the first verb in a
chain, so a second verb would run against every class in the namespace.

```php
use Illuminate\Database\Eloquent\Model;

arch('every model guards mass assignment')
    ->expect('App')
    ->classes()
    ->extending(Model::class)
    ->toGuardMassAssignment();

arch('every model matches its table name')
    ->expect('App')
    ->classes()
    ->extending(Model::class)
    ->toMatchTableName();
```

## What you are accepting

These are arch expectations, so they inherit arch's behaviour:

- **One violation per run.** A rule failing across forty classes reports the
  first and stops.
- **`@pest-arch-ignore-line` suppresses any of them.** Police its use with an
  arch test of your own if that matters to you:

  ```php
  arch('no source file suppresses an architecture rule')
      ->expect('App')
      ->not->toUse('@pest-arch-ignore-line');
  ```
- **An empty layer passes.** A typo'd namespace turns a rule green. Assert the
  layer is non-empty separately if you need that guard.

## Editor and agent support

The package ships a Laravel Boost skill, `enforcing-arch-rails`, and a
guideline. Boost discovers them at `resources/boost/skills/` and
`resources/boost/guidelines/` for every installed package, so a consuming
project picks them up by running:

```bash
php artisan boost:update
```

The skill explains which verb covers which case and how to scope or exempt one;
the guideline is the short form injected into the project's AI guidelines.

## Licence

MIT.
