<?php

use Dashworthy\PestPluginArchRails\Core\ClassMember;
use Dashworthy\PestPluginArchRails\Core\MethodSource;
use Dashworthy\PestPluginArchRails\Queries\SqlInspector;
use Dashworthy\PestPluginArchRails\Queries\SqlText;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\AnonymousClassQuery;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Queries\DynamicQueries;

it('passes dynamic method calls, dynamic classes and ::query() outside a resource', function () {
    expect((new SqlInspector)->findings(objectDescription(DynamicQueries::class)))->toBe([]);
});

it('reads an anonymous class inside a method as part of the method', function () {
    expect((new SqlInspector)(objectDescription(AnonymousClassQuery::class)))->toContain('column() calls DB::raw()');
});

it('reads nothing from a class without a source file', function () {
    $class = new ReflectionClass(ArrayObject::class);

    expect(ClassMember::of($class))->toBe([])
        ->and(ClassMember::imports($class))->toBe([]);
});

it('parses a file that does not exist as no nodes', function () {
    expect(MethodSource::parseFile('/no/such/file.php'))->toBe([]);
});

it('tells SQL from prose', function (string $text, bool $isSql) {
    expect(SqlText::contains($text))->toBe($isSql);
})->with([
    'a SELECT' => ['SELECT id FROM orders', true],
    'a lower-case query' => ['select id from orders', false],
    'a CASE WHEN' => ['CASE WHEN total > 0 THEN 1 END', true],
    'a CASE on a column' => ['CASE orders.status WHEN 1 THEN 2 END', true],
    'a function call' => ['COALESCE(total, 0)', true],
    'two keywords' => ['total IS NULL', true],
    'IN and AND' => ['status IN (?, ?) AND total > 0', true],
    'one keyword' => ['Approve OR reject', false],
    'NULL alone' => ['NULL', false],
    'shouted prose' => ['READ THE TERMS FIRST', false],
    'a capitalised word that ends in a keyword' => ['ORDERS', false],
    'an upper-case word before a bracket in prose' => ['Tap MAX (the button)', false],
]);
