<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Closure;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;

final readonly class QueryPassedInRule implements ValidationRule
{
    /**
     * @param  Builder<Order>  $orders
     */
    public function __construct(private Builder $orders) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->orders->count() >= 10) {
            $fail('Too many orders.');
        }

        if ((clone $this->orders)->whereKey($value)->exists()) {
            $fail('The order is already listed.');
        }

        $open = (clone $this->orders)->where(
            fn (Builder $query): Builder => $query->where('open', true),
        );

        if ($open->doesntExist()) {
            $fail('No order is open.');
        }
    }
}
