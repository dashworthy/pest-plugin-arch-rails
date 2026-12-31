<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Closure;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class RelationExistsRule implements ValidationRule
{
    public function __construct(private Order $order) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->order->lines()->where('sku', $value)->exists()) {
            $fail('The order already has this line.');
        }
    }
}
