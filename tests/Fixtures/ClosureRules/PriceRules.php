<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

final class PriceRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public function toArray(): array
    {
        return ['price' => ['required', function ($attribute, $value, $fail) {}]];
    }
}
