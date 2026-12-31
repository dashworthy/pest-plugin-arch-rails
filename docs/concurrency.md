# Concurrency

Rules that keep two requests from changing the same row at once.

## Actions write only the rows they locked

```php
arch('actions write only rows they locked')
    ->expect('App\Domains')
    ->classes()
    ->extending(App\Actions\Action::class)
    ->toWriteOnlyLockedRows();
```

`toWriteOnlyLockedRows()` is for action classes that run inside a database
transaction. Every model row the class writes must be one it read under a row
lock in the same class, so a concurrent request cannot change the row between
the action's checks and its write:

```php
$story = $data->project->stories()->lockForUpdate()->findOrFail($data->story->id);
$story->update(['status' => StoryStatus::Draft]);
```

A lock taken somewhere else, such as in a precondition or a controller, does
not count. The action re-reads the row itself.

These calls on a model are writes: `save`, `saveQuietly`, `update`,
`updateQuietly`, `delete`, `deleteQuietly`, `forceDelete`, `restore`,
`increment`, `decrement`, `incrementEach`, `decrementEach`, `push`, `touch`,
and the pivot writes `sync`, `syncWithoutDetaching`, `attach`, `detach`,
`updateExistingPivot` and `toggle` on `$model->relation()`. A pivot write is
checked on the model that owns the relation.

## What passes

The rule follows each write's receiver back to where the row came from:

- A chain that contains `lockForUpdate()` or `sharedLock()`:
  `Order::query()->lockForUpdate()->findOrFail($id)->update(...)`.
- A row the class creates: `new Order`, `Order::create()`, `->create()`,
  `Order::make()`, `->make()`, `->replicate()`, `firstOrCreate()`,
  `updateOrCreate()`, `createOrFirst()` and the `Quietly` and `force` forms.
- A variable whose latest assignment before the write, in the same method, is
  one of those. Calls that return the same row, such as `forceFill()`,
  `fill()`, `refresh()` and `load()`, are followed to the row they return.
- A `foreach`, an index such as `$lines[1]`, a `->first()` on a variable, or a
  closure passed to a method such as `->each()`, over rows read with a lock.
- A variable a closure takes with `use`, or an arrow function captures, that
  passes in the enclosing method.
- A parameter of a private or protected method, when every call to that method
  in the class passes a row that passes. This is followed through helper after
  helper, so a row locked in `handle()` and passed to `retire()` and on to a
  trait's `changeStatus()` passes.
- A value a private helper of the class returns, when every `return` in it
  passes.

## What fails

- A property, such as `$data->story`: the row came in through the data object
  and was not re-read under a lock. A variable taken from one fails the same
  way.
- A chain or a variable that reads a row without a lock: `find*`, `first*`,
  `sole`, `get`, `all`, `cursor`, `lazy` and the `paginate` methods, and
  `fresh()`, which reads the row again without a lock.
- A parameter of a public method, or of a protected method nothing in the class
  calls, such as the `handle()` the base action calls.
- A variable that nothing assigns before the write.
- A conditional whose branches do not all pass.

A failure names the method, the line and the row, and says how to fix it:

```text
Expecting App\Domains\Specs\Stories\Actions\EndStoryApprovalAction to write
only rows it locked, but handle() line 32 calls update() on $data->story,
which it did not read with lockForUpdate(). Re-read the row under a lock
first, such as ->lockForUpdate()->findOrFail($data->story->id).
```

```text
... but handle() line 46 calls save() on $run, read with findOrFail() on line
43 without lockForUpdate(). Add ->lockForUpdate() to the query, before
->findOrFail().
```

The whole class is read: every method, with the closures and arrow functions
inside it, and each trait it uses. A failure in a trait names the trait and
points at the class.

## What is not checked

- A builder write, such as `Order::query()->where(...)->update(...)` or
  `$story->tasks()->delete()`, is one SQL statement, so it is not checked.
- A write on `$this` or a property of `$this`.
- A write on a parameter or a typed property whose type is not a model, such
  as a data object's own `save()`.
- `delete()`, `forceDelete()`, `restore()` and `push()` with arguments, as on
  a filesystem or a collection: a model's take none.
- A private method nothing calls, and a trait method the class does not call:
  the classes that call it check it.

## Edges

- A query locked with `->lock()` rather than `lockForUpdate()` or
  `sharedLock()` is not recognised.
- A row read through a relation of a locked row, such as
  `$story->tasks()->first()`, fails, as it should. Rows reached through a
  collection method on a relation (`$story->tasks()->each(...)`) are trusted
  when the owner was locked.
- `$relation->save($model)` writes `$model`, which is not checked.
- A dynamic call (`$model->{$method}()`), and a row returned by a function or a
  method of another class, cannot be followed and are not checked.
