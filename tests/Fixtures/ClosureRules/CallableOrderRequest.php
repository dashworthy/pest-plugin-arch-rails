<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class CallableOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', $this->inStock(...)],
        ];
    }

    private function inStock(string $attribute, mixed $value, callable $fail): void {}
}
