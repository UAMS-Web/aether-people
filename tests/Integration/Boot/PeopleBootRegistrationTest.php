<?php

declare(strict_types=1);

use Illuminate\Events\Dispatcher;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Events\EntrySaving;
use Statamic\Events\RevisionSaving;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\EditingScope\EnforcePeopleEditingScope;
use UAMSWeb\Aether\People\EditingScope\EnforcePeopleScopeOnProviderSync;
use UAMSWeb\Aether\People\EditingScope\PeopleEditingScopeRegistrar;
use UAMSWeb\Aether\People\Listeners\StripProviderPeopleVirtualFieldsOnEntrySaving;
use UAMSWeb\Aether\People\ServiceProvider;
use UAMSWeb\Aether\People\Workday\MakeWorkdayFieldsReadOnly;
use UAMSWeb\Aether\People\Workday\RestoreWorkdayManagedFields;
use UAMSWeb\Aether\People\Workday\WorkdayToolingRegistrar;

/**
 * What the add-on registers while it boots, with nothing to switch off: the computed fields on the
 * `people` collection and the entry listeners, in the order they run.
 *
 * @command vendor/bin/pest tests/Integration/Boot/PeopleBootRegistrationTest.php
 */
covers(ServiceProvider::class, PeopleEditingScopeRegistrar::class, WorkdayToolingRegistrar::class);

/**
 * The classes registered as listeners of an event, read from the class listeners' closures.
 *
 * @return list<string>
 */
function bootListenerClasses(string $event): array
{
    $classes = [];

    foreach (app(Dispatcher::class)->getListeners($event) as $listener) {
        $listenerClass = new ReflectionFunction(mustBe(Closure::class, $listener, 'a listener'))->getStaticVariables()['listener'] ?? null;

        if (is_string($listenerClass)) {
            $classes[] = $listenerClass;
        }
    }

    return $classes;
}

/**
 * How many times a class is registered as a listener of an event.
 *
 * @param  string  $listener  A listener class, or `Class@method` for one that handles the event in another method
 */
function bootListenerCount(string $event, string $listener): int
{
    return count(array_filter(bootListenerClasses($event), fn (string $class): bool => $class === $listener));
}

it('registers the shared computed fields on the people collection', function (): void {
    $callbacks = Collection::getComputedCallbacks('people');

    foreach (['display_name_full', 'full_name', 'searchable', 'separated_active_query'] as $handle) {
        expect($callbacks->has($handle))->toBeTrue("people should register {$handle}");
    }
});

it('registers no clinical computed field, which aether-clinical registers', function (): void {
    $callbacks = Collection::getComputedCallbacks('people');

    foreach (['clinical_title', 'appointment_context', 'hide_medical_ontology', 'clinical_provider_profile_eligible_query', 'regions', 'portal'] as $handle) {
        expect($callbacks->has($handle))->toBeFalse("people should not register {$handle}");
    }
});

it('subscribes the virtual-field listener exactly once', function (): void {
    // Statamic discovers the classes under `src/Listeners`, so a second `Event::listen` for the same class
    // would run the listener twice per event
    expect(bootListenerCount(EntrySaving::class, StripProviderPeopleVirtualFieldsOnEntrySaving::class))->toBe(1);
});

it('subscribes the editing scope listeners in order', function (): void {
    $classes = bootListenerClasses(EntrySaving::class);

    expect(bootListenerCount(EntrySaving::class, EnforcePeopleEditingScope::class))->toBe(1)
        ->and(bootListenerCount(EntrySaving::class, EnforcePeopleScopeOnProviderSync::class))->toBe(1)
        ->and(array_flip($classes)[EnforcePeopleEditingScope::class])->toBeLessThan(array_flip($classes)[EnforcePeopleScopeOnProviderSync::class]);
});

it('subscribes the Workday listeners after the editing scope ones', function (): void {
    $classes = bootListenerClasses(EntrySaving::class);
    $save = RestoreWorkdayManagedFields::class.'@handleEntrySaving';

    expect(bootListenerCount(EntryBlueprintFound::class, MakeWorkdayFieldsReadOnly::class))->toBe(1)
        ->and(bootListenerCount(EntrySaving::class, $save))->toBe(1)
        ->and(bootListenerCount(RevisionSaving::class, RestoreWorkdayManagedFields::class.'@handleRevisionSaving'))->toBe(1)
        ->and(array_flip($classes)[EnforcePeopleScopeOnProviderSync::class])->toBeLessThan(array_flip($classes)[$save]);
});

it('offers the lenses as Live Preview targets and serves the Public pages rows while it boots', function (): void {
    expect(Collection::getComputedCallbacks('people')->has('lens_preview_url_academic'))->toBeTrue()
        ->and(cp_route('people-public-pages', ['person' => 'abc']))->toEndWith('/people/abc/public-pages');
});
