<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class ClosureOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', function ($attribute, $value, $fail) {
                $fail('Out of stock.');
            }],
        ];
    }
}
