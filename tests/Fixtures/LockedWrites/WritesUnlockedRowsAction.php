<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\OrderLine;

final class WritesUnlockedRowsAction
{
    public function dataProperty(OrderData $data): void
    {
        $data->order->update(['status' => 'shipped']);
    }

    public function takenFromData(OrderData $data): void
    {
        $order = $data->order;
        $order->save();
    }

    public function readWithoutLock(OrderData $data): void
    {
        $order = Order::query()->findOrFail($data->order->id);
        $order->update(['status' => 'read']);
    }

    public function chainWithoutLock(): void
    {
        Order::query()->where('number', 1)->first()->delete();
    }

    public function fresh(OrderData $data): void
    {
        $data->order->fresh()->touch();
    }

    public function publicParameter(Order $order): void
    {
        $order->restore();
    }

    protected function protectedParameter(Order $order): void
    {
        $order->forceDelete();
    }

    public function neverAssigned(): void
    {
        $order->saveQuietly();
    }

    public function reassigned(OrderData $data): void
    {
        $order = Order::query()->lockForUpdate()->findOrFail($data->order->id);
        $order = $data->order->refresh();
        $order->updateQuietly(['status' => 'open']);
    }

    public function looped(OrderData $data): void
    {
        foreach ($data->order->lines as $line) {
            $line->deleteQuietly();
        }
    }

    public function closure(OrderData $data): void
    {
        $data->order->lines->each(fn (OrderLine $line) => $line->incrementEach(['quantity' => 1]));
    }

    public function oneBranchUnlocked(OrderData $data): void
    {
        $order = $data->order->id > 0 ? Order::query()->lockForUpdate()->findOrFail(1) : $data->order;
        $order->push();
    }

    public function pivot(OrderData $data): void
    {
        $data->order->tags()->syncWithoutDetaching([1]);
    }

    public function closeOrder(OrderData $data): void
    {
        $this->close(Order::query()->lockForUpdate()->findOrFail($data->order->id));
        $this->close($data->order);
    }

    private function close(Order $order): void
    {
        $order->decrementEach(['total' => 1]);
    }
}
