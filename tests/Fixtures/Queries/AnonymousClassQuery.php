<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Illuminate\Support\Facades\DB;

final class AnonymousClassQuery
{
    public function column(): object
    {
        return new class
        {
            public function total(): mixed
            {
                return DB::raw('count(*) as total');
            }
        };
    }
}
