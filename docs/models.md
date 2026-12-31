# Models

Eloquent table names, mass assignment and the keys a table stores.

## Models guard mass assignment and match their table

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

`toGuardMassAssignment()` passes for a model that declares `$fillable` or
`$guarded`, or relies on the fully guarded default; `toMatchTableName()` passes
when the class name resolves the table Laravel would derive from it.

## Models store keys, not copies

```php
use Illuminate\Database\Eloquent\Model;

arch('every model stores keys, not copies')
    ->expect('App')
    ->classes()
    ->extending(Model::class)
    ->toStoreKeysNotCopies();
```

A table that points at another row stores that row's key, never a copy of its
attributes. `reported_by_name` and `reported_by_email` beside, or instead of, a
`reported_by` foreign key go stale when the person changes their name, and
outlive them when they are deleted. Store the key with `nullOnDelete()` and
read the name through the relation; a deleted person then reads as a deleted
person.

`toStoreKeysNotCopies()` reads the columns of each model's table and fails a
column named `{prefix}_name` or `{prefix}_email` when any of these holds:

- `{prefix}` is a `BelongsTo` relation on the model, in snake case:
  `lastEditor()` names `last_editor_email`.
- `{prefix}` or `{prefix}_id` is a column of the table: `linked_by` beside
  `linked_by_name`, or `user_id` beside `user_email`.
- `{prefix}` matches one of the related prefixes, which default to `*_by`,
  `actor`, `holder` and `previous_holder`: `reported_by_name` fails with no key
  at all.

The table's own `name` and `email` columns, and names such as `first_name` or
`display_name`, pass. The failure names every copied column:

```
Expecting App\Models\Issue to store keys, not copies, but
issues.reported_by_name and issues.reported_by_email copy a related row. Store
reported_by as a foreign key and read the name through its relation.
```

Pass your own copied attributes, and your own related prefixes, in which `*`
matches any part of a name:

```php
    ->toStoreKeysNotCopies(['name', 'email', 'avatar_url'], ['*_by', 'owner', 'assignee']);
```

An empty list of copied attributes, an attribute that is not a snake_case
column name, or a related prefix that is a bare `*` or not snake_case throws
when the rule is built. An empty list of related prefixes is allowed: only
relations and key columns are then read.

### It needs the migrated test database

This verb reads the live schema, so run it in a test that boots the
application and migrates the test database, such as one that extends your
`TestCase` and uses `RefreshDatabase`:

```php
pest()->extend(Tests\TestCase::class)->use(RefreshDatabase::class)->in('Arch');
```

The columns are read through the model's own connection, with
`getSchemaBuilder()->getColumnListing()`. With no connection, a connection that
cannot be read, or a table that has no columns because it is not migrated, the
rule fails with a message that says so, rather than passing.

## Edges

- `$table`, the `#[Table]` attribute and an overridden `getTable()` are all
  honoured. A table qualified with a schema (`reporting.widgets`) is compared
  by the part after the last dot.
- A `Pivot` without `$table` is expected to use Eloquent's singular pivot name
  (`role_user`); a `MorphPivot` and ordinary models use the plural.
- `$fillable`, `$guarded`, and the `#[Fillable]`, `#[Guarded]` and
  `#[Unguarded]` attributes are read the way Eloquent reads them, including
  from parent classes. A global `Model::unguard()` left on elsewhere does not
  affect the result.
- A `getTable()` that throws, for example because it needs the container, is
  reported as a violation naming the exception.
- A class caught by the selector that is not a model is reported, not skipped.
  Abstract models pass without being checked. A custom table name is a
  violation by design: exclude it with `->ignoring(...)`.
- `toStoreKeysNotCopies()` finds relations by their declared return type: a
  public, non-static method with no required parameters that returns
  `BelongsTo` or a subclass such as `MorphTo`. A relation method without a
  return type is not seen, so its copy is caught only by a key column or a
  related prefix. A copy held inside a JSON column is not read.
