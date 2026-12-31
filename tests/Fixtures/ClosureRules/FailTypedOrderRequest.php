<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class FailTypedOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', [$this, 'inStock']],
        ];
    }

    public function inStock(string $attribute, mixed $value, Closure $fail): void {}
}
