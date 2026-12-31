<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class NestedTraitOrderRequest extends FormRequest
{
    use BuildsOrderRules;

    public function rules(): array
    {
        return $this->referenceRules();
    }
}
