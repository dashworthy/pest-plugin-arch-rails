<?php

use Dashworthy\PestPluginArchRails\Queries\SqlInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\ChainedQueries;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\ClosureJoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\ClosureUnionQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\ConstantSqlQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\CrossJoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\DatabaseRawQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\DatabaseTableQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\ExpressionQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\GridBase;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\GridSql;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\HeredocSqlQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\InterpolatedSqlQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\JoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\KeywordsQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\LeftJoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\NestedClosureQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\NullsafeRawQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\OrderGrid;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\PlainQueries;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\PropertySqlQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\QualifiedJoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\SelectRawQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\SqlTextQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\StaticJoinQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\StaticRawQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\TraitSqlQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\UnionQuery;
use Pest\Arch\Exceptions\ArchExpectationFailedException;
use PHPUnit\Framework\AssertionFailedError;

it('passes plain queries, transactions, locks, collection joins and unions, and prose', function () {
    expect((new SqlInspector)->findings(objectDescription(PlainQueries::class)))->toBe([]);
});

it('reports a class that writes SQL', function (string $class, string $what, string $member) {
    expect((new SqlInspector)(objectDescription($class)))
        ->toStartWith("Expecting {$class} to write no SQL, but {$member} {$what} on line ");
})->with([
    'selectRaw' => [SelectRawQuery::class, 'calls ->selectRaw()', 'read()'],
    'nullsafe orderByRaw' => [NullsafeRawQuery::class, 'calls ->orderByRaw()', 'read()'],
    'static whereRaw on a model' => [StaticRawQuery::class, 'calls Order::whereRaw()', 'read()'],
    'static join on a model' => [StaticJoinQuery::class, 'calls Order::join()', 'read()'],
    'DB::table' => [DatabaseTableQuery::class, 'calls DB::table()', 'read()'],
    'DB::raw' => [DatabaseRawQuery::class, 'calls DB::raw()', 'read()'],
    'new Expression' => [ExpressionQuery::class, 'builds a raw new Expression()', 'read()'],
    'join with an operator' => [JoinQuery::class, 'calls ->join()', 'read()'],
    'join with a closure' => [ClosureJoinQuery::class, 'calls ->join()', 'read()'],
    'join with a table and a column' => [QualifiedJoinQuery::class, 'calls ->join()', 'read()'],
    'leftJoin' => [LeftJoinQuery::class, 'calls ->leftJoin()', 'read()'],
    'crossJoin on a table' => [CrossJoinQuery::class, 'calls ->crossJoin()', 'read()'],
    'union of a builder' => [UnionQuery::class, 'calls ->union()', 'read()'],
    'union of a closure' => [ClosureUnionQuery::class, 'calls ->union()', 'read()'],
    'SQL text' => [SqlTextQuery::class, "writes the SQL 'SELECT id FROM orders'", 'read()'],
    'two keywords' => [KeywordsQuery::class, "writes the SQL 'status IN (?, ?) AND total > 0'", 'read()'],
    'interpolated SQL' => [InterpolatedSqlQuery::class, "writes the SQL '{...} IS NOT NULL'", 'condition()'],
    'heredoc SQL' => [HeredocSqlQuery::class, "writes the SQL 'SELECT id FROM {...}'", 'condition()'],
    'constant' => [ConstantSqlQuery::class, "writes the SQL 'TIMESTAMPDIFF(SECOND, created_at, decided_at)'", 'constant WAITED'],
    'property default' => [PropertySqlQuery::class, "writes the SQL 'COALESCE(SUM(total), 0)'", 'property $total'],
    'arrow function inside a closure' => [NestedClosureQuery::class, 'calls ->groupByRaw()', 'read()'],
]);

it('names the line of the offending call, not the start of its chain', function () {
    $finding = (new SqlInspector)->findings(objectDescription(SelectRawQuery::class))[0];

    $line = lineOf(SelectRawQuery::class, '->selectRaw(');

    expect($finding->line)->toBe($line)
        ->and($finding->message)->toContain("on line {$line}");
});

it('reads the traits a class uses and names the trait', function () {
    expect((new SqlInspector)(objectDescription(TraitSqlQuery::class)))
        ->toContain('but total() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\WritesSql calls DB::raw()');
});

it('lists every violation in line order, one per line', function () {
    $findings = (new SqlInspector)->findings(objectDescription(ChainedQueries::class));

    expect(array_map(fn ($finding): int => $finding->line, $findings))->toBe([16, 17])
        ->and($findings[1]->message)->toContain('calls ->join()');
});

it('points the arch failure at the offending line', function () {
    try {
        expect(ChainedQueries::class)->toWriteNoSql()->ensureLazyExpectationIsVerified();
    } catch (ArchExpectationFailedException $failure) {
        expect($failure->toCollisionEditor()->getLine())->toBe(16);

        return;
    }

    throw new RuntimeException('expected a failure');
});

it('points the arch failure at the class when the SQL is in a trait', function () {
    try {
        expect(TraitSqlQuery::class)->toWriteNoSql()->ensureLazyExpectationIsVerified();
    } catch (ArchExpectationFailedException $failure) {
        expect($failure->toCollisionEditor()->getLine())->toBe(7);

        return;
    }

    throw new RuntimeException('expected a failure');
});

it('passes a class that extends an allowed class', function () {
    expect((new SqlInspector([GridBase::class]))->findings(objectDescription(OrderGrid::class)))->toBe([]);
});

it('passes an allowed class itself', function (string $class) {
    expect((new SqlInspector([GridBase::class, GridSql::class]))->findings(objectDescription($class)))->toBe([]);
})->with([GridBase::class, GridSql::class]);

it('reports an allowed class\'s sibling', function () {
    expect((new SqlInspector([GridSql::class]))(objectDescription(OrderGrid::class)))
        ->toContain('or move the SQL into '.GridSql::class.' or a class that extends it.');
});

it('suggests a migration when no class is allowed', function () {
    expect((new SqlInspector)(objectDescription(SelectRawQuery::class)))->toEndWith('or move the SQL into a migration.');
});

it('registers as an arch expectation', function () {
    expect(PlainQueries::class)->toWriteNoSql()->ensureLazyExpectationIsVerified();
    expect(OrderGrid::class)->toWriteNoSql(allowedIn: [GridBase::class])->ensureLazyExpectationIsVerified();

    expect(fn () => expect(SelectRawQuery::class)->toWriteNoSql()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'calls ->selectRaw()');
});
