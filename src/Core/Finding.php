<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

final readonly class Finding
{
    public function __construct(
        public string $message,
        public string $file,
        public int $line,
    ) {}
}
