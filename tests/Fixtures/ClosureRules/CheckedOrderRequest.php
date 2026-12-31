<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class CheckedOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return ['quantity' => ['required', 'integer', 'max:'.InStockAfterValidator::most()]];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [new InStockAfterValidator];
    }
}
