<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

trait WritesOrders
{
    protected function reopen(Order $order): void
    {
        $order->update(['status' => 'open']);
    }

    protected function cancel(Order $order): void
    {
        $order->update(['status' => 'cancelled']);
    }
}
