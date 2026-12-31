<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class ChainedQueries
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()
            ->selectRaw('count(*) as total')
            ->join('people', 'people.id', '=', 'orders.user_id')->whereRaw('1 = 1')
            ->get();
    }
}
