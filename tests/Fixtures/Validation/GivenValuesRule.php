<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation;

use Closure;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;

final readonly class GivenValuesRule implements ValidationRule
{
    /**
     * @param  Collection<int, string>  $skus
     */
    public function __construct(private Collection $skus, private Order $order, private int $most) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->skus->count() >= $this->most || $this->skus->contains($value) || $this->order->shipped()) {
            $fail('The line cannot be added.');
        }
    }
}
