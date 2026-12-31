## Architecture rules

This project installs `dashworthy/pest-plugin-arch-rails`, which registers eighteen
Pest expectations, grouped by area:

- Messaging: `toBeQueued`, `toBeQueuedAfterCommit`, `toBeSync`,
  `toDeclareNotificationChannels`, `toUseMarkdownMailTemplates`
- Models: `toMatchTableName`, `toGuardMassAssignment`
- Http: `toAuthorizeWithGate`, `toUseFormRequests`, `toThrowNoValidationExceptions`,
- Http: `toAuthorizeWithGate`, `toUseFormRequests`, `toBuildNoClosureRules`,
  `toUseResourceVerbs`, `toReturnJsonResources`, `toFetchNothing`, `toWordNothing`,
  `toMatchGateAbilities`
- Models: `toMatchTableName`, `toGuardMassAssignment`, `toStoreKeysNotCopies`
- Http: `toAuthorizeWithGate`, `toUseFormRequests`, `toUseResourceVerbs`,
  `toReturnJsonResources`, `toFetchNothing`, `toWordNothing`, `toMatchGateAbilities`
- Queries: `toWriteNoSql`
- Concurrency: `toWriteOnlyLockedRows`
- Modules: `toUseApprovedDirectories`, `toUseDirectorySuffixes`
- Coverage: `toHaveTests`

Rules:

- Use them inside an ordinary `arch()` chain. There is no separate DSL. The one
  exception is `toMatchGateAbilities`, which takes a list of permission names.
- Give each verb its own `arch()` call: Pest applies `->extending(...)` and
  similar selectors only to the first verb in a chain.
- When you add a notification, mailable, job, model, controller, form request or API resource, add or
  extend the `arch()` test that covers it rather than leaving the new class
  unasserted.
- Prefer asserting a deliberate choice (`toBeSync()`) over excluding a class
  with `->ignoring(...)`.
- Do not silence a failure with `@pest-arch-ignore-line`.
- Where a `toUseApprovedDirectories()` rule lists a module's approved
  directories, put every new class in one of them. If none fits, stop and ask
  the user to approve a new directory, saying why the existing ones do not
  fit. Do not create the directory, add it to the list or exempt the class
  with `->ignoring(...)` until they agree.
- Where a `toUseDirectorySuffixes()` rule names a directory's suffix, end every
  new class in that directory with it. Rename the class rather than exempting
  it.
- When `toHaveTests()` fails, it names the exact test path to create. Create
  the test at that path. Do not add the class to the `$exempt` list to silence
  it.
- Where a `toStoreKeysNotCopies()` rule covers a model, store a foreign key
  to the related row, with `nullOnDelete()`, and read its name and email
  through the relation. Do not add a `{relation}_name` or `{relation}_email`
  column, beside the key or in its place, and do not keep one to show a
  deleted person: a null key reads as a deleted person.
- Where a `toUseFormRequests()` rule covers a controller, validate in a form
  request. Do not take a plain `Request` or call `->validate()` in the action.
- Where a `toThrowNoValidationExceptions()` rule covers a class, refuse with
  any other exception, such as one named for the refusal. Do not create, throw
  or extend `ValidationException`, or call a validator's `validate()`, there.
  Let the controller or form request catch the refusal and turn it into a
  field's error.
- Where a `toBuildNoClosureRules()` rule covers a form request, write each
  check Laravel's own rules do not make as a rule class or an after-validator
  that `after()` returns, and test it on its own. Do not put a closure, a
  first-class callable or `Closure $fail` in the request, its traits or the
  helpers `rules()` calls.
- Where a `toUseResourceVerbs()` rule covers a controller, name an invokable
  controller for a resource action, such as `StoreOrderReviewController`, and
  give a resource controller only `index()` to `destroy()`. Rename a domain
  verb such as Submit or Approve into the resource it creates, rather than
  adding the verb to the list.
- Where a `toReturnJsonResources()` rule covers a controller, give every
  action a `JsonResource` subclass as its return type. Create a resource
  rather than returning an array or model.
- Where a `toWriteNoSql()` rule covers a class, write no SQL there: no
  `selectRaw()`, `whereRaw()`, `DB::raw()`, `DB::table()`, query `join()` or
  `union()`, or SQL text in a string. Read through Eloquent models,
  relationships and the query builder's own methods, or move the query into a
  class the rule's `allowedIn` list names (or one extending it). Do not add a
  class to `allowedIn` to silence the rule.
- Where a `toWriteOnlyLockedRows()` rule covers an action, re-read every row
  it writes under a lock in the action itself, such as
  `$data->project->stories()->lockForUpdate()->findOrFail($data->story->id)`,
  and write to that variable. Do not write to `$data->story` or a row read
  without a lock, and do not rely on a lock a precondition took.
- Where a `toFetchNothing()` rule covers a resource, load data in the
  controller, eager-loading the relations the resource reads, and pass it in.
  Where it covers a validation rule or an after-validator, move a check that
  must hold when the write runs into a precondition of the write's action, or
  pass the loaded value in. In the class, do not call a model's static
  methods, `::query()`, `DB`, `load()`, a relationship method such as
  `$this->lines()`, or any method of a query builder passed in.
- Where a `toWordNothing()` rule covers a resource, return raw values (names,
  ids, counts, seconds, ISO 8601 times, enum values) and write the words in the
  frontend. Do not build sentences, pluralise, format dates for people or
  translate in the resource.
