<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

class UpdateOrderRequest extends BaseOrderRequest
{
    public function rules(): array
    {
        return $this->referenceRules();
    }
}
