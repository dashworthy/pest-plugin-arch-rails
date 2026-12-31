<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class NestedClosureQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        $reader = function (): Collection {
            $query = fn () => Order::query()->groupByRaw('status');

            return $query()->get();
        };

        return $reader();
    }
}
