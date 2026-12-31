<?php

use Dashworthy\PestPluginArchRails\Concurrency\LockedWriteInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\CreatesRowsAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\LocksBeforeWritingAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\SkipsOtherWritesAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\TraitWriteAction;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\WritesOrders;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\WritesUnlockedRowsAction;
use Pest\Arch\Exceptions\ArchExpectationFailedException;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $class
 * @return list<string>
 */
function lockedWriteMessages(string $class): array
{
    return array_map(fn ($finding): string => $finding->message, (new LockedWriteInspector)->findings(objectDescription($class)));
}

/**
 * @return array<string, array{string, string, string}>
 */
function unlockedWriteCases(): array
{
    $lineOf = fn (string $code): int => lineOf(WritesUnlockedRowsAction::class, $code);
    $relock = 'which it did not read with lockForUpdate(). Re-read the row under a lock first, such as ->lockForUpdate()->findOrFail(';
    $rows = 'which it did not read with lockForUpdate(). Read the rows under a lock first, such as ->lockForUpdate()->get().';

    return [
        'a property of the data object' => ['dataProperty()', '$data->order->update(', "calls update() on \$data->order, {$relock}\$data->order->id)."],
        'a variable taken from the data object' => ['takenFromData()', '$order->save();', sprintf('calls save() on $order, taken from $data->order on line %d, %s$data->order->id).', $lineOf('$order = $data->order;'), $relock)],
        'a variable read without a lock' => ['readWithoutLock()', "\$order->update(['status' => 'read']);", sprintf('calls update() on $order, read with findOrFail() on line %d without lockForUpdate(). Add ->lockForUpdate() to the query, before ->findOrFail().', $lineOf('$order = Order::query()->findOrFail('))],
        'a chain that reads one row without a lock' => ['chainWithoutLock()', '->first()->delete()', sprintf('calls delete() on Order::query()->where(...)->first(), read with first() on line %d without lockForUpdate(). Add ->lockForUpdate() to the query, before ->first().', $lineOf('->first()->delete()'))],
        'a fresh copy' => ['fresh()', '->fresh()->touch()', sprintf('calls touch() on $data->order->fresh(), read with fresh() on line %d without lockForUpdate(). Re-read the row under a lock instead, such as ->lockForUpdate()->findOrFail($data->order->id).', $lineOf('->fresh()->touch()'))],
        'a parameter of a public method' => ['publicParameter()', '$order->restore();', "calls restore() on \$order, a parameter of publicParameter(), {$relock}\$order->id)."],
        'a parameter of a method nothing in the class calls' => ['protectedParameter()', '$order->forceDelete();', "calls forceDelete() on \$order, a parameter of protectedParameter(), {$relock}\$order->id)."],
        'a variable never assigned' => ['neverAssigned()', '$order->saveQuietly();', "calls saveQuietly() on \$order, assigned nowhere before it, {$relock}\$order->id)."],
        'a locked variable assigned again' => ['reassigned()', '$order->updateQuietly(', sprintf('calls updateQuietly() on $order, taken from $data->order on line %d, %s$data->order->id).', $lineOf('$order = $data->order->refresh();'), $relock)],
        'a loop over rows not read with a lock' => ['looped()', '$line->deleteQuietly();', sprintf('calls deleteQuietly() on $line, taken from $data->order->lines on line %d, %s', $lineOf('foreach ($data->order->lines as $line)'), $rows)],
        'a closure over rows not read with a lock' => ['closure()', '$line->incrementEach(', sprintf('calls incrementEach() on $line, taken from $data->order->lines on line %d, %s', $lineOf('$data->order->lines->each('), $rows)],
        'one branch without a lock' => ['oneBranchUnlocked()', '$order->push();', sprintf('calls push() on $order, taken from $data->order on line %d, %s$data->order->id).', $lineOf(': $data->order;'), $relock)],
        'a pivot write on the data object' => ['pivot()', '->syncWithoutDetaching(', "calls syncWithoutDetaching() on \$data->order->tags(), {$relock}\$data->order->id)."],
        'a private helper one caller passes an unlocked row' => ['close()', '$order->decrementEach(', sprintf('calls decrementEach() on $order, passed $data->order on line %d, %s$data->order->id).', $lineOf('$this->close($data->order);'), $relock)],
    ];
}

it('passes rows read under a lock, created rows and writes that are not to a row', function (string $class) {
    expect(lockedWriteMessages($class))->toBe([]);
})->with([
    'locked rows, locked loops, closures, helpers and uncalled trait methods' => LocksBeforeWritingAction::class,
    'created rows' => CreatesRowsAction::class,
    'builder writes, $this, objects that are not models and writes with arguments' => SkipsOtherWritesAction::class,
]);

it('reports each way a class writes a row it did not lock', function (string $member, string $write, string $what) {
    $line = lineOf(WritesUnlockedRowsAction::class, $write);

    expect(lockedWriteMessages(WritesUnlockedRowsAction::class))
        ->toContain(sprintf('Expecting %s to write only rows it locked, but %s line %d %s', WritesUnlockedRowsAction::class, $member, $line, $what));
})->with(unlockedWriteCases());

it('reports every unlocked write, one finding per write', function () {
    expect(lockedWriteMessages(WritesUnlockedRowsAction::class))->toHaveCount(count(unlockedWriteCases()));
});

it('reads the traits a class uses and names the trait', function () {
    expect((new LockedWriteInspector)(objectDescription(TraitWriteAction::class)))
        ->toContain('but archive() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\WritesInTrait line ')
        ->toContain('calls delete() on $data->order, which it did not read with lockForUpdate().');
});

it('follows a row through the trait methods a class calls, and leaves out those it does not', function () {
    expect(lockedWriteMessages(TraitWriteAction::class))
        ->toHaveCount(2)
        ->and(lockedWriteMessages(TraitWriteAction::class)[1])
        ->toContain(sprintf('but reopen() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites\WritesOrders line %d calls update() on $order, passed $data->order on line %d,', lineOf(WritesOrders::class, "'open'"), lineOf(TraitWriteAction::class, '$this->reopen(')));
});

it('points the arch failure at the write', function () {
    try {
        expect(WritesUnlockedRowsAction::class)->toWriteOnlyLockedRows()->ensureLazyExpectationIsVerified();
    } catch (ArchExpectationFailedException $failure) {
        expect($failure->toCollisionEditor()->getLine())->toBe(lineOf(WritesUnlockedRowsAction::class, '$data->order->update('));

        return;
    }

    throw new RuntimeException('expected a failure');
});

it('registers as an arch expectation', function () {
    expect(LocksBeforeWritingAction::class)->toWriteOnlyLockedRows()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(TraitWriteAction::class)->toWriteOnlyLockedRows()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'to write only rows it locked');
});
