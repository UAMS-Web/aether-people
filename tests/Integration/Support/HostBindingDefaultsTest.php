<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\ComputedFields\Registration\ProvidersPeopleSharedCollectionComputedsRegistrar;
use UAMSWeb\Aether\People\Contracts\PublicationCitations;
use UAMSWeb\Aether\People\ServiceProvider;
use UAMSWeb\Aether\People\Support\MissingHostBindingException;
use UAMSWeb\Aether\People\Support\UnboundPublicationCitations;
use UAMSWeb\Aether\People\Tests\Support\HostFakes;

covers(ServiceProvider::class, UnboundPublicationCitations::class, MissingHostBindingException::class);

/**
 * The add-on reads one host-bound contract for its own features. A host that does not bind it still boots,
 * and the missing contract is refused by name at first use (UAMS-Web/aether-people#144).
 *
 * @command  vendor/bin/pest tests/Integration/Support/HostBindingDefaultsTest.php
 */

/**
 * Put the container in the state of a host that binds no contract, and run the add-on's own
 * registration again, as it runs on that host.
 */
function hostWithoutProviderBindings(): void
{
    app()->offsetUnset(PublicationCitations::class);

    $provider = app()->getProvider(ServiceProvider::class);
    expect($provider)->toBeInstanceOf(ServiceProvider::class);

    $provider?->register();
}

it('binds a refusing default for the host-bound contract', function (): void {
    hostWithoutProviderBindings();

    expect(app(PublicationCitations::class))->toBeInstanceOf(UnboundPublicationCitations::class);
});

it('builds the shared computeds registrar on a host that binds no contract', function (): void {
    hostWithoutProviderBindings();

    expect(fn (): ProvidersPeopleSharedCollectionComputedsRegistrar => app(ProvidersPeopleSharedCollectionComputedsRegistrar::class))
        ->not->toThrow(Throwable::class);
});

it('refuses by name when publication citations are first needed', function (): void {
    hostWithoutProviderBindings();

    expect(fn (): array => app(PublicationCitations::class)->enrichResearchPublicationSelectSets([]))
        ->toThrow(MissingHostBindingException::class, 'The add-on needs a host binding for UAMSWeb\Aether\People\Contracts\PublicationCitations, and none is bound. Bind it in the host.');
});

it('lets a host binding replace the default, bound before or after the add-on registers', function (): void {
    hostWithoutProviderBindings();

    $citations = HostFakes::publicationCitations();
    app()->singleton(PublicationCitations::class, fn (): PublicationCitations => $citations);

    expect(app(PublicationCitations::class))->toBe($citations);

    // A host that bound before the add-on registered keeps its binding when registration runs again
    app()->getProvider(ServiceProvider::class)?->register();

    expect(app(PublicationCitations::class))->toBe($citations);
});
