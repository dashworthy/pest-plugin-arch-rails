<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EachOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'lines.*' => Rule::forEach(fn ($value, $attribute) => ['integer', 'min:1']),
        ];
    }
}
