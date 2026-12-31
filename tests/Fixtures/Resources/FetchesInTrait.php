<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

trait FetchesInTrait
{
    public function latest(): ?Order
    {
        return Order::query()->latest()->first();
    }
}
