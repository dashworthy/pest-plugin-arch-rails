<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

final class UntypedReceiverResource
{
    /** @param  Order  $order */
    public function count($order): int
    {
        return $order->lines()->count();
    }
}
