<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

final class DynamicQueries
{
    public function read(object $query, string $method, string $class): mixed
    {
        $query->{$method}('id');
        $class::{$method}();
        $made = new $class;

        return [$made, $class::query(), (fn () => null)(), $query?->{$method}()];
    }
}
