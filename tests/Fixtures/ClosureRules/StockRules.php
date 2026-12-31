<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

final class StockRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return ['reference' => ['required', self::inStock()]];
    }

    private static function inStock(): callable
    {
        return function ($attribute, $value, $fail) {};
    }
}
