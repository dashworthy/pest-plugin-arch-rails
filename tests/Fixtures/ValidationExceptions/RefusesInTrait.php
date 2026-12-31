<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ValidationExceptions;

use Illuminate\Validation\ValidationException;

trait RefusesInTrait
{
    public function refuse(): never
    {
        throw ValidationException::withMessages(['order' => 'The order is closed.']);
    }
}
