<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class ClosureUnionQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()->union(fn ($query) => $query->from('archived_orders'))->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
