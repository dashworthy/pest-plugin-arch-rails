<?php

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\StoredKeys;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'edited_by_person');
    }
}
