<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeopleListingComputedValues;

uses(MockeryPHPUnitIntegration::class);

covers(ProviderPeopleListingComputedValues::class);

/**
 * Regression tests for the people `searchable` computed and its separation inputs.
 *
 * Guards the UAMS-Web/uams-statamic-archive#802 `separated` -> `clinical_separated_query` handle rename (the
 * computed reads were initially missed) and the `searchable` dependency on `hidden_from_provider_list_query`.
 *
 * @command vendor/bin/pest tests/Integration/ComputedFields/ProviderPeopleListingComputedValuesTest.php
 */

/**
 * Build a mocked entry whose get() resolves from $data honoring defaults.
 *
 * @param  array<mixed>  $data  Field handle => stored value
 */
function providerPeopleListingSearchableMockEntry(array $data, string $status = 'published'): Entry
{
    $entry = Mockery::mock(Entry::class);

    $entry->shouldReceive('get')->andReturnUsing(
        fn (string $key, $default = null) => $data[$key] ?? $default
    );

    $entry->shouldReceive('status')->andReturn($status);

    return mustBe(Entry::class, $entry, 'the entry double');
}

/**
 * The service as the container builds it.
 */
function providerPeopleListingSearchableService(): ProviderPeopleListingComputedValues
{
    return app(ProviderPeopleListingComputedValues::class);
}

it('is searchable when neither separated nor hidden', function (): void {
    expect(
        providerPeopleListingSearchableService()->computeSearchable(
            providerPeopleListingSearchableMockEntry([])
        )
    )->toBeTrue();
});

it('is not searchable when hidden from provider list', function (): void {
    $entry = providerPeopleListingSearchableMockEntry([
        'hidden_from_provider_list_query' => true,
    ]);

    expect(providerPeopleListingSearchableService()->computeSearchable($entry))->toBeFalse();
});

it('is not searchable during active separation window', function (): void {
    $entry = providerPeopleListingSearchableMockEntry([
        'clinical_separated_query' => true,
        'separated_start_date' => Carbon::yesterday()->toDateString(),
        'separated_end_date' => Carbon::tomorrow()->toDateString(),
    ]);

    expect(providerPeopleListingSearchableService()->isSeparatedActive($entry))->toBeTrue();
    expect(providerPeopleListingSearchableService()->computeSearchable($entry))->toBeFalse();
});

it('ignores the legacy separated handle in computeds', function (): void {
    // The pre-rename `separated` key must be ignored after the UAMS-Web/uams-statamic-archive#802 rename.
    $entry = providerPeopleListingSearchableMockEntry([
        'separated' => true,
        'separated_start_date' => Carbon::yesterday()->toDateString(),
        'separated_end_date' => Carbon::tomorrow()->toDateString(),
    ]);

    expect(providerPeopleListingSearchableService()->isSeparatedActive($entry))->toBeFalse();
    expect(providerPeopleListingSearchableService()->computeSearchable($entry))->toBeTrue();
});

it('reads the renamed handle in the separated unpublish query', function (): void {
    $entry = providerPeopleListingSearchableMockEntry([
        'clinical_separated_query' => true,
        'separated_end_date' => Carbon::yesterday()->toDateString(),
    ]);

    expect(
        providerPeopleListingSearchableService()->computeSeparatedUnpublishQuery($entry)
    )->toBeTrue();
});

it('flags a separation for unpublishing only once its end date has passed', function (mixed $separated, ?string $end, bool $expected): void {
    Carbon::setTestNow('2026-10-08 12:00:00');

    try {
        $data = ['separated_end_date' => $end];
        if ($separated !== 'omit') {
            $data['clinical_separated_query'] = $separated;
        }

        $entry = providerPeopleListingSearchableMockEntry($data);

        expect(providerPeopleListingSearchableService()->computeSeparatedUnpublishQuery($entry))->toBe($expected);
    } finally {
        Carbon::setTestNow();
    }
})->with([
    'ended yesterday' => [true, '2026-10-07', true],
    'ends today' => [true, '2026-10-08', false],
    'ends tomorrow' => [true, '2026-10-09', false],
    'not separated' => [false, '2026-10-07', false],
    'no separated flag' => ['omit', '2026-10-07', false],
    'no end date' => [true, null, false],
]);

it('reads a separation as active only for a published entry within its dates', function (array $data, string $status, bool $expected): void {
    Carbon::setTestNow('2026-10-08 12:00:00');

    try {
        $entry = providerPeopleListingSearchableMockEntry($data, $status);

        expect(providerPeopleListingSearchableService()->isSeparatedActive($entry))->toBe($expected)
            ->and(providerPeopleListingSearchableService()->computeSearchable($entry))->toBe(! $expected);
    } finally {
        Carbon::setTestNow();
    }
})->with([
    'within' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-01', 'separated_end_date' => '2026-10-31'], 'published', true],
    'starts today' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-08', 'separated_end_date' => '2026-10-31'], 'published', true],
    'ends today' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-01', 'separated_end_date' => '2026-10-08'], 'published', true],
    'starts tomorrow' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-09', 'separated_end_date' => '2026-10-31'], 'published', false],
    'ended yesterday' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-01', 'separated_end_date' => '2026-10-07'], 'published', false],
    'draft' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-01', 'separated_end_date' => '2026-10-31'], 'draft', false],
    'not separated' => [['separated_start_date' => '2026-10-01', 'separated_end_date' => '2026-10-31'], 'published', false],
    'no start date' => [['clinical_separated_query' => true, 'separated_end_date' => '2026-10-31'], 'published', false],
    'no end date' => [['clinical_separated_query' => true, 'separated_start_date' => '2026-10-01'], 'published', false],
]);

it('is searchable only at the Full visibility level', function (string $level, bool $expected): void {
    $entry = providerPeopleListingSearchableMockEntry(['visibility_level' => $level]);

    expect(providerPeopleListingSearchableService()->computeSearchable($entry))->toBe($expected);
})->with([
    'full' => ['full', true],
    'listed' => ['listed', false],
    'references only' => ['references', false],
    'withheld' => ['withheld', false],
]);
