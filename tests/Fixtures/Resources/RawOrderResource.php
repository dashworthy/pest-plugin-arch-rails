<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Carbon\CarbonImmutable;
use LogicException;

final class RawOrderResource
{
    private const string STATUS = 'in_review';

    /**
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    public function toArray(OrderStatus $status, CarbonImmutable $at, array $counts, int $stage, int $visit): array
    {
        if ($status->value === 'Not A Status') {
            throw new LogicException('An order has no words for '.$status->value);
        }

        return [
            'Status Label' => $status->label(),
            'status' => $status->value,
            'tone' => $status->tone(),
            'default' => self::STATUS,
            'kind' => match ($status->value) {
                'In Review' => 'in-review',
                default => 'other',
            },
            'at' => $at->toIso8601String(),
            'lines' => $counts["{$status->value}_lines"] ?? 0,
            'key' => $stage.':'.$visit,
            'slug' => "{$stage}-{$visit}",
            'attribute' => $this->attribute('Created At'),
            'columns' => $this->attribute(['First Name', 'Last Name']),
        ];
    }

    private function attribute(mixed $name): mixed
    {
        return $name;
    }
}
