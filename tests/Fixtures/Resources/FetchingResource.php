<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Facades\DB;

/**
 * Each method fetches once, on its own line, in the order the test lists them.
 *
 * @mixin Order
 */
final class FetchingResource
{
    public function __construct(public Order $resource, private Order $order) {}

    public function staticModelCall(): mixed
    {
        return Order::find(1);
    }

    public function staticStatuses(): mixed
    {
        return Order::statuses();
    }

    public function queryOnAnything(): mixed
    {
        return ReportQuery::query();
    }

    public function databaseFacade(): mixed
    {
        return DB::table('orders')->count();
    }

    public function loadCount(): mixed
    {
        return $this->resource->loadCount('lines');
    }

    public function loadMissing(): mixed
    {
        return $this->resource->loadMissing('lines');
    }

    public function fresh(): mixed
    {
        return $this->order->fresh();
    }

    public function relationThroughMixin(): mixed
    {
        return $this->lines()->count();
    }

    public function relationWithoutTerminal(): mixed
    {
        return $this->resource->lines();
    }

    public function relationOnProperty(): mixed
    {
        return $this->order->user()->first();
    }

    public function relationInClosure(): mixed
    {
        return array_map(fn (Order $order): int => $order->lines()->count(), [$this->order]);
    }

    public function nullsafeRelation(): mixed
    {
        return $this->resource?->lines()?->exists();
    }
}
