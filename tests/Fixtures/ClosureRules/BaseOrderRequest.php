<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

use Illuminate\Foundation\Http\FormRequest;

abstract class BaseOrderRequest extends FormRequest
{
    use BuildsReferenceRules;
}
