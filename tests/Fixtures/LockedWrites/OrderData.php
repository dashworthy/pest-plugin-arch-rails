<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\LockedWrites;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\NotAModel;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;

final readonly class OrderData
{
    public function __construct(
        public Order $order,
        public NotAModel $note,
    ) {}
}
