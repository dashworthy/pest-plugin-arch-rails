<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final readonly class GridSql
{
    public function tags(string $table): string
    {
        return "(SELECT GROUP_CONCAT(tags.name) FROM taggables JOIN tags ON tags.id = taggables.tag_id WHERE taggables.taggable_id = {$table}.id)";
    }
}
