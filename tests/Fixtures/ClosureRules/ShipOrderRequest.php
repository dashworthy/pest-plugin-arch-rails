<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class ShipOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return $this->shippingRules();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function shippingRules(): array
    {
        return ShippingRules::rules();
    }
}
