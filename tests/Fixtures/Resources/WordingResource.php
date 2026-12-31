<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Each method words once, on its own line, in the order the test lists them.
 */
final class WordingResource
{
    public const string HEADING = 'Your orders';

    public string $empty = 'No orders yet';

    /**
     * @param  Collection<int, string>  $names
     * @param  list<string>  $list
     */
    public function __construct(private int $count, private CarbonImmutable $at, private Collection $names, private array $list, private OrderStatus $status) {}

    public function concatenation(): string
    {
        return 'order #'.$this->count;
    }

    public function interpolation(): string
    {
        return "{$this->count} orders";
    }

    public function capitalised(): string
    {
        return 'Shipped';
    }

    public function sprintf(): string
    {
        return sprintf('%d', $this->count);
    }

    public function numberFormat(): string
    {
        return number_format($this->count);
    }

    public function translation(): string
    {
        return __('orders.heading');
    }

    public function implodeWithGlue(): string
    {
        return implode(',', $this->list);
    }

    public function plural(): string
    {
        return Str::plural('order', $this->count);
    }

    public function number(): string
    {
        return (string) Number::format($this->count);
    }

    public function format(): string
    {
        return $this->at->format('Y-m-d');
    }

    public function diffForHumans(): string
    {
        return $this->at->diffForHumans();
    }

    public function collectionJoin(): string
    {
        return $this->names->join(', ');
    }

    public function closure(): array
    {
        return array_map(fn (string $name): string => 'by '.$name, $this->list);
    }

    public function appended(): string
    {
        $line = (string) $this->count;
        $line .= ' more';

        return $line;
    }

    public function label(): string
    {
        return $this->status->label();
    }

    public function tone(): string
    {
        return $this->status->tone();
    }
}
