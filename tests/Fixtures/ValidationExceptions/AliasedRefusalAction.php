<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions;

use Illuminate\Validation\ValidationException as Refusal;

final class AliasedRefusalAction
{
    public function handle(): void
    {
        throw Refusal::withMessages(['order' => 'The order is closed.']);
    }
}
