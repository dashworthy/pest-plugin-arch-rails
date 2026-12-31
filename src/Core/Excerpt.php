<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

final class Excerpt
{
    private const int MAX_LENGTH = 60;

    public static function of(string $value): string
    {
        $flat = (string) preg_replace('/\s+/', ' ', $value);

        return mb_strlen($flat) > self::MAX_LENGTH ? mb_substr($flat, 0, self::MAX_LENGTH).'...' : $flat;
    }
}
