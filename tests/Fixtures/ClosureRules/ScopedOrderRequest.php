<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScopedOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', Rule::exists('orders', 'reference')->where('team_id', 1)],
            'line' => ['required', Rule::in(array_map(fn (int $line): string => "line-{$line}", [1, 2]))],
        ];
    }
}
