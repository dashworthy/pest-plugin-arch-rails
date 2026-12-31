<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Illuminate\Support\Facades\DB;

abstract class GridBase
{
    public function column(): mixed
    {
        return DB::raw('CONCAT(first_name, " ", last_name)');
    }
}
