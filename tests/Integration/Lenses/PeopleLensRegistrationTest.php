<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Lenses\LensDescriptor;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

/**
 * Coverage for the lens registration extension point (UAMS-Web/aether-people#180): an add-on registers a lens by
 * handle, and a `people_lenses.lenses` entry for the same handle wins.
 *
 * @covers \UAMSWeb\Aether\People\Lenses\PeopleLensRegistry
 *
 * @param  array<string, mixed>  $override
 * @return array<string, mixed>
 */
function registeredLensRow(array $override = []): array
{
    return array_merge(['template' => 'clinical/show', 'route' => 'clinical/{slug}', 'sites' => ['health']], $override);
}

it('registers a lens by handle without touching the host config', function (): void {
    $registry = app(PeopleLensRegistry::class);
    $registry->register('clinical', registeredLensRow());

    $clinical = mustBe(LensDescriptor::class, $registry->get('clinical'), 'clinical');

    expect($clinical->handle)->toBe('clinical')
        ->and($clinical->template)->toBe('clinical/show')
        ->and($clinical->route)->toBe('clinical/{slug}')
        ->and($clinical->activeOnSite('health'))->toBeTrue()
        ->and(config('people_lenses.lenses.clinical'))->toBeNull();
});

it('resolves one registry for the whole application, so a registration reaches every reader', function (): void {
    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());

    expect(app(PeopleLensRegistry::class))->toBe(app(PeopleLensRegistry::class))
        ->and(app(PeopleLensRegistry::class)->activeOnSite('health'))->toHaveKey('clinical');
});

it('keeps the shipped lenses beside a registered one', function (): void {
    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());

    expect(array_keys(app(PeopleLensRegistry::class)->all()))
        ->toBe(['clinical', 'provider', 'academic', 'institutional', 'researcher', 'general']);
});

it('replaces a registration with the configured entry of the same handle', function (): void {
    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());
    config()->set('people_lenses.lenses.clinical', ['template' => 'host/show', 'route' => 'host/{slug}', 'sites' => ['*']]);

    $clinical = mustBe(LensDescriptor::class, app(PeopleLensRegistry::class)->get('clinical'), 'clinical');

    // The whole row is the host's, not a merge of the two
    expect($clinical->template)->toBe('host/show')
        ->and($clinical->route)->toBe('host/{slug}')
        ->and($clinical->sites)->toBe(['*']);
});

it('disables a registered lens when the config sets its handle to false', function (): void {
    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());
    config()->set('people_lenses.lenses.clinical', false);

    expect(app(PeopleLensRegistry::class)->get('clinical'))->toBeNull()
        ->and(app(PeopleLensRegistry::class)->all())->not->toHaveKey('clinical');
});

it('reads a registration after the lenses config was loaded from the config cache', function (): void {
    // A cached config is a plain array loaded before any add-on boots, and it holds no registration
    $cached = config('people_lenses');
    config()->set('people_lenses', $cached);

    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());

    expect(app(PeopleLensRegistry::class)->get('clinical'))->toBeInstanceOf(LensDescriptor::class)
        ->and(config('people_lenses.lenses'))->not->toHaveKey('clinical');
});

it('keeps the registered lenses when the lens config is malformed', function (): void {
    app(PeopleLensRegistry::class)->register('clinical', registeredLensRow());
    config()->set('people_lenses.lenses', 'not-an-array');

    expect(array_keys(app(PeopleLensRegistry::class)->all()))->toBe(['clinical']);
});

it('replaces an earlier registration of the same handle', function (): void {
    $registry = app(PeopleLensRegistry::class);
    $registry->register('clinical', registeredLensRow());
    $registry->register('clinical', registeredLensRow(['template' => 'clinical/second']));

    $clinical = mustBe(LensDescriptor::class, $registry->get('clinical'), 'clinical');

    expect($clinical->template)->toBe('clinical/second');
});

it('validates a registered descriptor like a configured one', function (): void {
    $registry = app(PeopleLensRegistry::class);
    $registry->register('broken', ['route' => 'broken/{slug}']);

    expect($registry->get('broken'))->toBeNull();
});

it('refuses to register a lens with an empty handle', function (): void {
    app(PeopleLensRegistry::class)->register('', registeredLensRow());
})->throws(InvalidArgumentException::class, 'non-empty handle');
