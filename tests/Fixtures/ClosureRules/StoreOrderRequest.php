<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Traits\Macroable;

class StoreOrderRequest extends FormRequest
{
    use Macroable;

    public function rules(): array
    {
        $fields = array_map(fn (string $field): string => "order.{$field}", ['name', 'note']);

        return Arr::dot([
            'order' => ['required', 'array'],
            'reference' => ['required', new InStockRule],
            ...array_fill_keys($fields, ['string']),
        ]);
    }

    public function toData(): OrderData
    {
        return OrderData::fromInput([]);
    }
}
