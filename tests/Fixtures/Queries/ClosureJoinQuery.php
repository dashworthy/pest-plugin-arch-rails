<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class ClosureJoinQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()->join('people', fn ($join) => $join->on('people.id', '=', 'orders.user_id'))->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
