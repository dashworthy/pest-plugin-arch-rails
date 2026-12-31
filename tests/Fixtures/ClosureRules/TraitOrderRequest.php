<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

class TraitOrderRequest extends FormRequest
{
    use BuildsReferenceRules;

    public function rules(): array
    {
        return $this->referenceRules();
    }
}
