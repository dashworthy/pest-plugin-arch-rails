<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

final class ShippingRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return ['address' => ['required', 'string'], ...StockRules::rules()];
    }
}
