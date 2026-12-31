<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Validation\AfterValidators;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\ShapingRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Collection;

final readonly class GivenValuesAfterValidator
{
    /**
     * @param  Collection<int, string>  $skus
     */
    public function __construct(private ShapingRequest $request, private Order $order, private Collection $skus) {}

    public function __invoke(Validator $validator): void
    {
        if ($this->request->user() === null || $this->order->shipped() || $this->skus->count() > 10) {
            $validator->errors()->add('skus', 'The lines cannot be added.');
        }
    }
}
