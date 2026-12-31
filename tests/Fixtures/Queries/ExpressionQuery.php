<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;

final class ExpressionQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return Order::query()->select(new Expression('1'))->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
