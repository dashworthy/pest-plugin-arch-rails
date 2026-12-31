<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\OrderLine;
use Illuminate\Support\Facades\DB;

/**
 * @mixin Order
 */
final class OrderResource
{
    use GuardsQueries;

    public function __construct(public Order $resource) {}

    /** @return array<string, mixed> */
    public function toArray(ShapingRequest $request): array
    {
        DB::listen(fn (): null => null);

        return [
            'id' => $this->resource->getKey(),
            'viewer' => $request->user(),
            'lines' => $this->resource->lines->map(fn (OrderLine $line): array => (new OrderLineResource($line))->toArray($request))->all(),
            'line_count' => $this->resource->lines->count(),
            'shipped' => $this->resource->shipped(),
            'buyer' => $this->resource->user?->getKey(),
            'statuses' => Order::class,
        ];
    }
}
