<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final class HeredocSqlQuery
{
    public function condition(string $table): string
    {
        return <<<SQL
            SELECT id
            FROM {$table}
            SQL;
    }
}
