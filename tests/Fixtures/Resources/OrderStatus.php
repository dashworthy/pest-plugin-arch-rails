<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

enum OrderStatus: string
{
    case InReview = 'in_review';

    public function label(): string
    {
        return 'In review';
    }

    public function tone(): string
    {
        return 'warning';
    }
}
