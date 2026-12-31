<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final class PropertySqlQuery
{
    public string $total = 'COALESCE(SUM(total), 0)';
}
