<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\OrderLine;

final class LocksBeforeWritingAction
{
    use WritesOrders;

    public function handle(OrderData $data): void
    {
        $order = Order::query()->whereKey($data->order->id)->lockForUpdate()->firstOrFail();
        $order->update(['status' => 'shipped']);
        $order->forceFill(['status' => 'open'])->save();
        $order->tags()->sync([1, 2]);
        $order->refresh()->touch();

        $shared = Order::query()->sharedLock()->findOrFail($data->order->id);
        $shared->increment('total');

        Order::query()->lockForUpdate()->findOrFail($data->order->id)->decrement('total');

        $reread = Order::query()->lockForUpdate()->findOrFail($data->order->id);
        $reread = $reread->refresh();
        $reread->save();

        $either = $data->order->id > 0
            ? Order::query()->lockForUpdate()->findOrFail(1)
            : Order::query()->lockForUpdate()->findOrFail(2);
        $either->save();

        $this->ship($order);
        $this->ship(Order::query()->lockForUpdate()->findOrFail(3));
        $this->reopen($order);
    }

    public function rows(OrderData $data): void
    {
        $line = $data->order->lines()->lockForUpdate()->findOrFail(1);
        $line->save();

        foreach ($data->order->lines()->lockForUpdate()->get() as $line) {
            $line->delete();
        }

        $lines = OrderLine::query()->whereIn('id', [1, 2])->lockForUpdate()->get()->keyBy('id');
        $lines->each(fn (OrderLine $line) => $line->update(['quantity' => 0]));
        $lines->each(function (OrderLine $line): void {
            $line->save();
        });
        $lines->each->touch();
        $lines[1]->save();
        $lines->first()->save();

        [$first] = OrderLine::query()->lockForUpdate()->get()->all();
        $first->save();
    }

    public function captured(OrderData $data): void
    {
        $order = Order::query()->lockForUpdate()->findOrFail($data->order->id);

        $later = function () use ($order): void {
            $order->save();
        };
        $arrow = fn () => $order->touch();

        tap($order)->update(['status' => 'open']);
        tap(Order::query()->lockForUpdate()->findOrFail(1), fn (Order $tapped) => $tapped->save());

        $locked = $this->locked($data);
        $locked->save();
        $this->locked($data)->delete();
    }

    private function ship(Order $order): void
    {
        $order->update(['status' => 'shipped']);
        $this->stamp($order);
    }

    private function stamp(Order $order): void
    {
        $order->touch();
    }

    private function unused(Order $order): void
    {
        $order->delete();
    }

    private function locked(OrderData $data): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($data->order->id);
    }
}
