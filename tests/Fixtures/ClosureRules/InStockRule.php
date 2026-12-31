<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class InStockRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        array_map(function (): void {}, []);
    }
}
