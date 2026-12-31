<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final class ConstantSqlQuery
{
    public const string WAITED = 'TIMESTAMPDIFF(SECOND, created_at, decided_at)';
}
