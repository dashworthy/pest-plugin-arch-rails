<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BuiltOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $inTeam = fn (string $table) => Rule::exists($table, 'id')->where('team_id', 1);

        return [
            'owner_id' => ['required', $inTeam('users')],
        ];
    }
}
