<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\ClosureRules;

final readonly class InStockAfterValidator
{
    public static function most(): int
    {
        return array_sum(array_map(function (): int {
            return 10;
        }, [1]));
    }

    public function __invoke(object $validator): void
    {
        array_map(function (): void {}, []);
    }
}
