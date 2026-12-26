<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use UAMSWeb\Aether\People\Entries\PersonEntry;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * Coverage for the People profile-page suppression (UAMS-Web/uams-statamic-archive#43, then the
 * visibility levels of UAMS-Web/aether-people#468).
 *
 * `PersonEntry::route()` returns null at every visibility level but Full, making `Entry::uri()`
 * short-circuit to null (a 404 for `people/{slug}`) while the entry stays published and queryable.
 * An unset value (legacy entries) reads as Full and keeps the collection route.
 *
 * The override is exercised with partial mocks so the logic is covered without
 * content or the Stache: `get()`, `collection()`, and `locale()` are the only
 * collaborators `route()` touches. The host site keeps the test that reads a
 * real `people` entry back through its Stache store.
 *
 * @command  vendor/bin/pest tests/Integration/Entries/PersonEntryTest.php
 */
uses(MockeryPHPUnitIntegration::class);

covers(PersonEntry::class);

/**
 * A partial PersonEntry whose `visibility_level` holds the given value, in a
 * collection whose route for `en` is the given template.
 *
 * @param  mixed  $level  The stored `visibility_level` value
 * @param  string|null  $collectionRoute  The collection's route template, or null for an un-routed collection
 */
function personEntryRouting(mixed $level, ?string $collectionRoute): PersonEntry
{
    // Make the collection answer with the given route template
    $collection = Mockery::mock();
    $collection->shouldReceive('route')
        ->with('en')
        ->andReturn($collectionRoute);

    // Make the entry read the given level and the collection above
    $entry = Mockery::mock(PersonEntry::class)->makePartial();
    $entry->shouldReceive('get')
        ->with(PersonVisibility::FIELD)
        ->andReturn($level);
    $entry->shouldReceive('collection')
        ->andReturn($collection);
    $entry->shouldReceive('locale')
        ->andReturn('en');

    // Narrow the mock to the class it extends
    if (! $entry instanceof PersonEntry) {
        throw new LogicException('Mockery did not return a partial PersonEntry.');
    }

    return $entry;
}

it('keeps the collection route at the Full level', function (): void {
    expect(personEntryRouting('full', 'people/{slug}')->route())->toBe('people/{slug}');
});

it('suppresses the route at every level below Full', function (string $level): void {
    // No profile page, so no route and Statamic 404s the URL
    expect(personEntryRouting($level, 'people/{slug}')->route())->toBeNull();
})->with(['listed', 'references', 'withheld']);

it('keeps the collection route when the level is unset (default routable)', function (): void {
    // Legacy entries saved before the field existed return null
    expect(personEntryRouting(null, 'people/{slug}')->route())->toBe('people/{slug}');
});

it('reads a value that is not a level as Full', function (mixed $stored): void {
    expect(personEntryRouting($stored, 'people/{slug}')->route())->toBe('people/{slug}');
})->with([
    'zero' => [0],
    'empty string' => [''],
    'false' => [false],
    'unknown level' => ['hidden'],
]);

it('returns null when the collection has no route', function (): void {
    expect(personEntryRouting('full', null)->route())->toBeNull();
});
