<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

trait BuildsReferenceRules
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function referenceRules(): array
    {
        return ['reference' => ['required', function ($attribute, $value, $fail) {}]];
    }
}
