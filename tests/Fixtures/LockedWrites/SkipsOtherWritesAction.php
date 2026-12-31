<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\NotAModel;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

final class SkipsOtherWritesAction
{
    public function __construct(private Order $order) {}

    public function handle(OrderData $data, NotAModel $note, object $disk): void
    {
        Order::query()->where('status', 'open')->update(['status' => 'closed']);
        $data->order->lines()->where('quantity', 0)->delete();
        $query = Order::query()->where('status', 'open');
        $query->increment('total');

        $this->order->save();
        $this->order->lines()->sync([1]);

        $note->save();
        $data->note->delete();
        $disk->delete('orders/1.pdf');
        $data->order->lines->push(new Order);
        $data->save();
    }
}
