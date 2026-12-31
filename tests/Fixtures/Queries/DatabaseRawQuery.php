<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DatabaseRawQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()->select(DB::raw('count(*) as total'))->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
