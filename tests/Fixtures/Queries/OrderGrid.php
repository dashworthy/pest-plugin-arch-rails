<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class OrderGrid extends GridBase
{
    /** @return Collection<int, mixed> */
    public function rows(): Collection
    {
        return Order::query()->selectRaw('SUM(total) as total')->join('people', 'people.id', '=', 'orders.user_id')->get();
    }
}
