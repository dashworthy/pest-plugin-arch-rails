<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

final readonly class OrderData
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(public array $lines) {}

    /**
     * @param  list<mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        return new self(array_map(function (mixed $line): string {
            return (string) $line;
        }, $input));
    }
}
