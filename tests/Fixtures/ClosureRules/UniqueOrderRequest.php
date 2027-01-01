<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Unique;

class UniqueOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', new Unique('orders', 'reference')->where(fn ($query) => $query->where('team_id', 1))],
        ];
    }
}
