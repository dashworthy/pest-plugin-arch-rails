<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

final class TraitWriteAction
{
    use WritesInTrait;
    use WritesOrders;

    public function reopenOrder(OrderData $data): void
    {
        $this->reopen($data->order);
    }
}
