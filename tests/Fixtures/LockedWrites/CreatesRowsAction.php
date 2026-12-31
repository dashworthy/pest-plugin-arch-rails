<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

final class CreatesRowsAction
{
    public function handle(OrderData $data): void
    {
        $order = new Order;
        $order->forceFill(['status' => 'open'])->save();
        (new Order)->save();

        $created = Order::create(['status' => 'open']);
        $created->tags()->attach([1]);

        $line = $data->order->lines()->create(['quantity' => 1]);
        $line->update(['quantity' => 2]);

        $made = Order::make(['status' => 'open']);
        $made->save();

        $copy = $data->order->replicate();
        $copy->save();

        $found = Order::firstOrCreate(['number' => 1]);
        $found->touch();

        $upserted = Order::query()->updateOrCreate(['number' => 2], ['status' => 'open']);
        $upserted->increment('total');
    }
}
