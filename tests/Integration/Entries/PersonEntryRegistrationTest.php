<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Entries\PersonEntry;
use UAMSWeb\Aether\People\ServiceProvider;
use UAMSWeb\Aether\Shared\Entries\EntryClassRegistry;

covers(ServiceProvider::class);

/**
 * The add-on registers its own entry class for `people` through `aether-shared`'s registry, which a host
 * reads to build each collection's entries (UAMS-Web/uams-statamic#1653).
 *
 * @command  vendor/bin/pest tests/Integration/Entries/PersonEntryRegistrationTest.php
 */
it('registers the person entry class for the people collection', function (): void {
    expect(app(EntryClassRegistry::class)->classFor('people'))->toBe(PersonEntry::class);
});

it('lists the person entry class among the registered classes', function (): void {
    expect(app(EntryClassRegistry::class)->classes())->toContain(PersonEntry::class);
});

it('registers under the configured collection handle', function (): void {
    // Rename the collection, then register the provider again
    config(['people.collection' => 'staff']);
    new ServiceProvider(app())->register();

    expect(app(EntryClassRegistry::class)->classFor('staff'))->toBe(PersonEntry::class);
});

it('registers no class for a collection it does not own', function (): void {
    expect(app(EntryClassRegistry::class)->classFor('pages'))->toBeNull();
});
