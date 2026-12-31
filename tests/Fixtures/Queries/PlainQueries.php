<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries;

use Dashworthy\PestPluginArchRails\Tests\Fixtures\Eloquent\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PlainQueries
{
    private const string HINT = 'Approve OR reject the order';

    public function lockedOrder(): ?Order
    {
        return DB::transaction(fn (): ?Order => Order::query()->where('status', 'open')->lockForUpdate()->first());
    }

    /**
     * @param  Collection<int, string>  $names
     * @param  list<string>  $list
     * @return list<string>
     */
    public function words(Collection $names, array $list): array
    {
        DB::listen(fn (): null => null);

        return [
            $names->join(', '),
            $names->join(', ', ' and '),
            Arr::join($list, ', ', ' and '),
            collect($list)->union([3 => 'more'])->join(','),
            collect($list)->union(collect($list)->all())->join(','),
            (string) collect($list)->crossJoin(['a', 'b'])->count(),
            'select a date from the list',
            'NULL',
            self::HINT,
        ];
    }
}
