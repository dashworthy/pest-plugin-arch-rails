<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final class InterpolatedSqlQuery
{
    public function condition(string $column): string
    {
        return "{$column} IS NOT NULL";
    }
}
