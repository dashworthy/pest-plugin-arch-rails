<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\DB;

final class LegacyQueryingRule implements Rule
{
    public function passes($attribute, $value): bool
    {
        return DB::table('orders')->where('id', $value)->exists();
    }

    public function message(): string
    {
        return 'No such order.';
    }
}
