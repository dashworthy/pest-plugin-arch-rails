<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QueriedOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', Rule::exists('orders', 'reference')->where(fn ($query) => $query
                ->where('team_id', 1)
                ->when(true, fn ($query) => $query->orWhere('open', true)))],
        ];
    }
}
