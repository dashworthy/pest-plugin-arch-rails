<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Closure;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Contracts\Validation\ValidationRule;

final class QueryingRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Order::query()->whereKey($value)->doesntExist()) {
            $fail('No such order.');
        }
    }
}
