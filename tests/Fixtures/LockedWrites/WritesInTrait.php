<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

trait WritesInTrait
{
    public function archive(OrderData $data): void
    {
        $data->order->delete();
    }
}
