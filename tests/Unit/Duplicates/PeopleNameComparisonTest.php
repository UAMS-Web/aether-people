<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Duplicates\PeopleNameComparison;

covers(PeopleNameComparison::class);

/**
 * Unit coverage for {@see PeopleNameComparison} (UAMS-Web/aether-people#569): when the suffix or the middle name of two
 * people with the same first and last name shows them to be different people.
 *
 * @command  vendor/bin/pest tests/Unit/Duplicates/PeopleNameComparisonTest.php
 */

/**
 * The compared parts of a made-up name.
 *
 * @return array{first: string, last: string, middle: string, suffix: string}
 */
function nameParts(string $middle = '', string $suffix = '', string $first = 'Ana', string $last = 'Rivera'): array
{
    $parts = PeopleNameComparison::partsOf([
        'first_name' => ['text' => $first],
        'middle_name' => ['text' => $middle],
        'last_name' => ['text' => $last],
        'generational_suffix' => $suffix,
    ]);

    if ($parts === null) {
        throw new LogicException('The name has a first and a last name');
    }

    return $parts;
}

it('reads the parts of a name without case, punctuation or extra spaces', function (): void {
    expect(PeopleNameComparison::partsOf([
        'first_name' => ['text' => ' Ana '],
        'middle_name' => ['text' => 'D.'],
        'last_name' => ['text' => "O'Neil"],
        'generational_suffix' => 'Jr.',
    ]))->toBe(['first' => 'ana', 'last' => 'o neil', 'middle' => 'd', 'suffix' => 'jr']);
});

it('gives no parts when the first or the last name is empty or the value is not a name', function (mixed $value): void {
    expect(PeopleNameComparison::partsOf($value))->toBeNull();
})->with([
    'no first name' => [['last_name' => ['text' => 'Rivera']]],
    'no last name' => [['first_name' => ['text' => 'Ana']]],
    'a first name that is not text' => [['first_name' => ['text' => 5], 'last_name' => ['text' => 'Rivera']]],
    'a name of punctuation' => [['first_name' => ['text' => '.'], 'last_name' => ['text' => 'Rivera']]],
    'text' => ['Ana Rivera'],
    'null' => [null],
]);

it('reads a suffix or a middle name that is missing or not text as empty', function (): void {
    expect(PeopleNameComparison::partsOf(['first_name' => ['text' => 'Ana'], 'last_name' => ['text' => 'Rivera'], 'generational_suffix' => 3, 'middle_name' => ['text' => ['x']]]))
        ->toBe(['first' => 'ana', 'last' => 'rivera', 'middle' => '', 'suffix' => '']);
});

it('says a different suffix differs, and an empty or equal one does not', function (string $left, string $right, bool $differs): void {
    expect(PeopleNameComparison::differences(nameParts(suffix: $left), nameParts(suffix: $right)))
        ->toBe($differs ? ['suffix'] : []);
})->with([
    'III and IV' => ['III', 'IV', true],
    'Jr and Sr' => ['Jr', 'Sr', true],
    'Jr and Jr.' => ['Jr', 'Jr.', false],
    'jr and JR' => ['jr', 'JR', false],
    'one empty' => ['Jr', '', false],
    'the other empty' => ['', 'Jr', false],
    'both empty' => ['', '', false],
]);

it('says a middle name that does not fit the other differs', function (string $left, string $right, bool $differs): void {
    expect(PeopleNameComparison::differences(nameParts($left), nameParts($right)))
        ->toBe($differs ? ['middle name'] : []);
})->with([
    'two full names' => ['Danielle', 'Edward', true],
    'the same full name' => ['Danielle', 'danielle', false],
    'an initial and the name it starts' => ['D', 'Danielle', false],
    'the name and the initial' => ['Danielle', 'D', false],
    'an initial with a period and the name' => ['D.', 'Danielle', false],
    'an initial and an initial with a period' => ['D', 'D.', false],
    'the same initial' => ['D', 'D', false],
    'two initials that differ' => ['D', 'E', true],
    'an initial the other name does not start with' => ['D', 'Edward', true],
    'the name and an initial it does not start with' => ['Edward', 'D', true],
    'one empty' => ['Danielle', '', false],
    'the other empty' => ['', 'Danielle', false],
    'both empty' => ['', '', false],
    'an initial and a name it does not start' => ['C.', 'Hartley', true],
    'M and Beth' => ['M', 'Beth', true],
    'two initials with a period and without' => ['E.', 'N', true],
    'a name and a two-word name' => ['Robert', 'Vincent Cunningham', true],
    'an initial with a nickname and another initial' => ['E. "Chuck"', 'W.', true],
    'an initial with a nickname and the same initial' => ['E. "Chuck"', 'E.', false],
    'an initial with a nickname in curled quotes and the name' => ["E. \u{201C}Chuck\u{201D}", 'Edward', false],
    'no middle name and a name' => ['', 'Nicole', false],
    'D. and Danielle' => ['D.', 'Danielle', false],
]);

it('reads a middle name that is only a nickname as empty', function (): void {
    expect(nameParts('"Chuck"')['middle'])->toBe('')
        ->and(nameParts('E. "Chuck"')['middle'])->toBe('e');
});

it('names both differences', function (): void {
    expect(PeopleNameComparison::differences(nameParts('Danielle', 'III'), nameParts('Edward', 'IV')))->toBe(['suffix', 'middle name']);
});

it('compares a first name that is an initial two people share, by their middle names', function (): void {
    expect(PeopleNameComparison::differences(nameParts('Lawson', first: 'G.', last: 'Smith'), nameParts('Richard', first: 'G.', last: 'Smith')))->toBe(['middle name'])
        ->and(PeopleNameComparison::differences(nameParts('Lawson', first: 'G.', last: 'Smith'), nameParts('L', first: 'G', last: 'Smith')))->toBe([]);
});

it('compares only people with the same first and last name', function (): void {
    expect(PeopleNameComparison::differences(nameParts('Danielle', 'III'), nameParts('Edward', 'IV', first: 'Bea')))->toBe([])
        ->and(PeopleNameComparison::differences(nameParts('Danielle', 'III'), nameParts('Edward', 'IV', last: 'Lopez')))->toBe([])
        ->and(PeopleNameComparison::differences(null, nameParts('Edward', 'IV')))->toBe([])
        ->and(PeopleNameComparison::differences(nameParts('Edward', 'IV'), null))->toBe([]);
});
