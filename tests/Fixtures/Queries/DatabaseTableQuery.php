<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DatabaseTableQuery
{
    /** @return Collection<int, mixed> */
    public function read(): Collection
    {
        return DB::table('orders')->get();
    }

    private function text(string $text): string
    {
        return $text;
    }
}
