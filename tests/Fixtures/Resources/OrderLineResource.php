<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\OrderLine;

final class OrderLineResource
{
    public function __construct(private OrderLine $line) {}

    /** @return array<string, mixed> */
    public function toArray(ShapingRequest $request): array
    {
        return ['id' => $this->line->getKey(), 'order' => $this->line->order?->getKey()];
    }
}
