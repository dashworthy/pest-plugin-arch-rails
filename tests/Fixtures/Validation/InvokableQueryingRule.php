<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Closure;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Contracts\Validation\InvokableRule;

final class InvokableQueryingRule implements InvokableRule
{
    public function __invoke(string $attribute, mixed $value, Closure $fail): void
    {
        if (Order::where('id', $value)->doesntExist()) {
            $fail('No such order.');
        }
    }
}
