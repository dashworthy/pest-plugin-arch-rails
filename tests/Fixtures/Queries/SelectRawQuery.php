<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Collection;

final class SelectRawQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()->selectRaw('count(*) as total')->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
