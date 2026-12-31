<?php

use Dashworthy\PestPluginArchRails\Http\ResourceWordingInspector;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\RawOrderResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\TraitWordingResource;
use Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\WordingResource;
use PHPUnit\Framework\AssertionFailedError;

/**
 * @param  class-string  $class
 * @return list<string>
 */
function wordingMessages(string $class, bool $allowEnumLabels = true): array
{
    return array_map(fn ($finding): string => $finding->message, (new ResourceWordingInspector($allowEnumLabels))->findings(objectDescription($class)));
}

/**
 * @return array<string, array{string, string}>
 */
function wordingCases(): array
{
    return [
        'a constant' => ['constant HEADING', "writes the words 'Your orders'"],
        'a property default' => ['property $empty', "writes the words 'No orders yet'"],
        'concatenation' => ['concatenation()', 'joins words with .'],
        'interpolation' => ['interpolation()', 'interpolates "{...} orders"'],
        'a capitalised literal' => ['capitalised()', "writes the words 'Shipped'"],
        'sprintf' => ['sprintf()', 'calls sprintf()'],
        'number_format' => ['numberFormat()', 'calls number_format()'],
        'a translation' => ['translation()', 'calls __()'],
        'implode with a literal glue' => ['implodeWithGlue()', 'calls implode()'],
        'Str::plural' => ['plural()', 'calls Str::plural()'],
        'Number' => ['number()', 'calls Number::format()'],
        'a date format' => ['format()', 'calls ->format()'],
        'diffForHumans' => ['diffForHumans()', 'calls ->diffForHumans()'],
        'a collection join with a spaced glue' => ['collectionJoin()', 'calls ->join()'],
        'concatenation inside a closure' => ['closure()', 'joins words with .'],
        'appending with .=' => ['appended()', 'joins words with .'],
    ];
}

/**
 * @return array<string, array{string, string}>
 */
function enumWordingCases(): array
{
    return [
        'an enum label' => ['label()', 'calls ->label()'],
        'an enum tone' => ['tone()', 'calls ->tone()'],
    ];
}

it('passes raw data: tokens, enum values and labels, ISO times, keys, lookups, comparisons and calls that write no words', function () {
    expect(wordingMessages(RawOrderResource::class))->toBe([]);
});

it('reports each way a resource words', function (string $member, string $what) {
    expect(implode("\n", wordingMessages(WordingResource::class, allowEnumLabels: false)))
        ->toContain("but {$member} {$what} on line");
})->with([...wordingCases(), ...enumWordingCases()]);

it('allows enum labels and tones by default', function () {
    $messages = implode("\n", wordingMessages(WordingResource::class));

    expect($messages)->not->toContain('calls ->label()')
        ->and($messages)->not->toContain('calls ->tone()')
        ->and(wordingMessages(WordingResource::class))->toHaveCount(count(wordingCases()));
});

it('tells the developer to return the raw value', function () {
    expect((new ResourceWordingInspector)(objectDescription(WordingResource::class)))
        ->toStartWith('Expecting '.WordingResource::class." to word nothing, but constant HEADING writes the words 'Your orders' on line ".lineOf(WordingResource::class, 'HEADING =').'.')
        ->toEndWith('and let the frontend write the words instead.');
});

it('reads the traits a resource uses', function () {
    expect((new ResourceWordingInspector)(objectDescription(TraitWordingResource::class)))
        ->toContain("heading() in trait Dashworthy\PestPluginArchRails\Tests\Fixtures\Resources\WordsInTrait writes the words 'All orders'");
});

it('registers as an arch expectation', function () {
    expect(RawOrderResource::class)->toWordNothing()->ensureLazyExpectationIsVerified();

    expect(fn () => expect(WordingResource::class)->toWordNothing()->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, "writes the words 'Your orders'");

    expect(fn () => expect(RawOrderResource::class)->toWordNothing(allowEnumLabels: false)->ensureLazyExpectationIsVerified())
        ->toThrow(AssertionFailedError::class, 'calls ->label()');
});
