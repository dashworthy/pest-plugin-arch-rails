<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class PriceOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return (new PriceRules)->toArray();
    }
}
