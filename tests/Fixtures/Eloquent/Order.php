<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Order extends Model
{
    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function shipped(): bool
    {
        return true;
    }

    public static function statuses(): array
    {
        return ['open', 'shipped'];
    }
}
