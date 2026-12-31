<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Illuminate\Support\Facades\DB;

trait GuardsQueries
{
    public function guard(): void
    {
        DB::listen(fn (): null => null);
    }
}
