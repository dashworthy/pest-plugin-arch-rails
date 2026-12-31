<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\AfterValidators;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\OrderLine;
use Illuminate\Contracts\Validation\Validator;

final readonly class QueryingAfterValidator
{
    public function __construct(private string $sku) {}

    public function __invoke(Validator $validator): void
    {
        if (OrderLine::query()->where('sku', $this->sku)->doesntExist()) {
            $validator->errors()->add('sku', 'No line has this SKU.');
        }
    }
}
