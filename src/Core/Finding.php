<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Core;

/**
 * One violation an inspector found: the failure message, and the file and line of the offending code.
 */
final readonly class Finding
{
    public function __construct(
        public string $message,
        public string $file,
        public int $line,
    ) {}
}
