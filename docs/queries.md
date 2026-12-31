# Queries

Where SQL may be written.

## SQL stays in migrations and the classes allowed to write it

```php
use App\Grids\GridSql;
use Dashworthy\Visualizations\Charts\Abstracts\Chart;
use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\Metrics\Abstracts\Metric;

arch('SQL is written only where it belongs')
    ->expect('App')
    ->classes()
    ->toWriteNoSql(allowedIn: [DataGrid::class, Metric::class, Chart::class, GridSql::class]);
```

`toWriteNoSql()` passes for a class that is, or extends, one of `$allowedIn`:
such a class is not read at all. Migrations live outside `App`, so the
selection never reaches them. Every other class fails when it:

- calls a query-builder method that takes SQL or a subquery, as a method,
  nullsafe or static call: `raw`, `selectRaw`, `whereRaw`, `orWhereRaw`,
  `havingRaw`, `orHavingRaw`, `orderByRaw`, `groupByRaw`, `fromRaw`,
  `selectSub`, `fromSub`, `joinSub`, `leftJoinSub`, `rightJoinSub`,
  `crossJoinSub`, `joinLateral`, `leftJoinLateral` or `unionAll`;
- joins or unions queries: `leftJoin`, `rightJoin`, `joinWhere` and their kin
  always, and `join`, `crossJoin` and `union` when they look like a query
  (below);
- calls the `DB` facade for anything that queries, such as `DB::table()`,
  `DB::select()`, `DB::raw()`, `DB::query()`, `DB::statement()`,
  `DB::connection()` or `DB::getPdo()`;
- builds a `new Illuminate\Database\Query\Expression(...)`;
- holds SQL text in a string, an interpolated string or a heredoc.

The whole class is read: every method, with the closures, arrow functions and
anonymous classes inside it, every property default and constant, and the same
in each trait the class uses. A failure names the member and the line, and the
arch failure points at that line; for SQL in a trait it names the trait and
points at the class.

The query builder's own methods (`where`, `whereIn`, `whereHas`, `orderBy`,
`lockForUpdate`, `withCount` and the rest) are not SQL, and pass.

## What counts as a query join

Collections have `join()`, `crossJoin()` and `union()` too, and `Str::join()`
and `Arr::join()` exist, so those three count only when they look like a query:

- `join()` with three or more arguments, a closure as its second, or a table
  name and a qualified column (`join('people', 'people.id')`). A
  collection's `join(', ')` or `join(', ', ' and ')` passes.
- `crossJoin()` whose first argument is a string, a table name.
- `union()` of anything but an array literal, `collect(...)`, or a call to
  `all()`, `toArray()`, `values()` or `keys()`, on a receiver that is not
  `collect(...)` itself.
- Called statically, `join()`, `crossJoin()`, `union()` and `raw()` count
  only on a model.

## What counts as SQL text

Only upper-case keywords count, as SQL is conventionally written, so prose and
identifiers never match. One of these is enough:

- `SELECT`, `GROUP BY`, `ORDER BY`, `PARTITION BY`, `CASE WHEN` (or
  `CASE column WHEN`), `LEFT JOIN` and its kin, `IS NULL`, `IS NOT NULL`,
  `INSERT INTO`, `DELETE FROM`, `UPDATE ... SET`;
- an upper-case SQL function called with no space before its bracket, such as
  `COALESCE(`, `CONCAT(`, `GROUP_CONCAT(`, `TIMESTAMPDIFF(`, `COUNT(`, `IF(`
  or `MAX(`.

Otherwise two different weaker keywords must appear together, such as `FROM`
and `WHERE`, or `IN (` and `AND`. `'Approve OR reject'` has one and passes.

## Calls on `DB` that pass

These never run a query of their own, so they pass anywhere: `transaction`,
`beginTransaction`, `commit`, `rollBack`, `afterCommit`, `transactionLevel`,
`listen`, `whenQueryingForLongerThan`, `enableQueryLog`, `disableQueryLog`,
`getQueryLog`, `flushQueryLog`, `logging`, `getDriverName` and
`prohibitDestructiveCommands`.

## Edges

- Lower-case SQL in a plain string (`'select id from orders'`) is not
  recognised. It is caught when it is passed to a raw method or `DB::raw()`.
- SQL built from pieces that each look harmless, such as a constant holding
  `' as total'` concatenated elsewhere, is caught only where a raw method or
  `DB` receives it.
- `->classes()` leaves out enums and traits. A trait is read through every
  class that uses it; an enum, such as one that adds a `whereRaw()` to a
  query it is handed, is not read. Select enums with `->enums()` in a rule of
  their own if they may hold queries.
- A dynamic call (`$query->{$method}()`, `$class::raw()`) cannot be read.
