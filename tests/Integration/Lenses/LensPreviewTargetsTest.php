<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\URL;
use Statamic\Stache\Repositories\CollectionRepository;
use UAMSWeb\Aether\People\Lenses\LensGate;
use UAMSWeb\Aether\People\Lenses\LensPreviewAddress;
use UAMSWeb\Aether\People\Lenses\LensSites;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Support\LensPreviewTargets;

covers(LensPreviewTargets::class, LensPreviewAddress::class, LensSites::class);

/**
 * The Live Preview targets of a person, one per lens (UAMS-Web/aether-people#552): what the target menu lists and
 * the full address each opens.
 *
 * @command vendor/bin/pest tests/Integration/Lenses/LensPreviewTargetsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('lens-preview-targets');

    $people = Collection::make('people');
    $people->routes('/people/{slug}');
    $people->save();

    Site::setSites([
        'default' => ['name' => 'Main site', 'locale' => 'en_US', 'url' => 'http://localhost/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => 'http://health.test/'],
        'cardiology' => ['name' => 'Cardiology', 'locale' => 'en_US', 'url' => 'http://cardiology.test/'],
    ]);
    config()->set('people_lenses.lenses', []);

    // Drop the targets the booted add-on already added from the configured lenses, so each test starts with none
    $repository = mustBe(CollectionRepository::class, Collection::getFacadeRoot(), 'the collection repository');
    $targets = new ReflectionProperty($repository, 'additionalPreviewTargets');
    $targets->setValue($repository, []);
});

/**
 * Make the gate admit the person on the named sites only.
 *
 * @param  array<mixed>  $sites
 */
function previewGateAdmits(array $sites): void
{
    $gate = Mockery::mock(LensGate::class);
    $gate->shouldReceive('passes')->andReturnUsing(static fn (EntryItem $person, Statamic\Sites\Site $site): bool => \in_array($site->handle(), $sites, true));
    app()->instance(LensGate::class, $gate);
}

/**
 * Persist a `people` entry on the default site.
 */
function previewTargetPerson(string $slug = 'spock'): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->locale('default');
    $entry->id($slug.'-id');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => ucfirst($slug)]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The target menu of a person: label to address, in the menu's order.
 *
 * @return array<string, string>
 */
function previewMenu(EntryItem $person): array
{
    $menu = [];

    foreach (mustBe(Illuminate\Support\Collection::class, $person->previewTargets(), 'the targets') as $target) {
        Assert::assertIsArray($target);
        $menu[mustBeString($target['label'], 'the label')] = mustBeString($target['url'], 'the address');
    }

    return $menu;
}

it('lists each active lens after the Entry target, and a lens registered by another add-on with no other change', function (): void {
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'sites' => ['health'], 'label' => 'Clinical provider profile']);
    app(PeopleLensRegistry::class)->register('late', ['template' => 'x', 'route' => 'late/{slug}', 'sites' => ['health']]);
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'x', 'route' => 'dormant/{slug}', 'sites' => []]);

    app(LensPreviewTargets::class)->register();

    $menu = previewMenu(previewTargetPerson());

    expect(array_keys($menu))->toBe(['Entry', 'Clinical provider profile', 'Late'])
        ->and($menu['Entry'])->toBe('http://localhost/people/spock');
});

it('adds nothing when no lens is active on a site', function (): void {
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'x', 'route' => 'dormant/{slug}', 'sites' => []]);

    app(LensPreviewTargets::class)->register();

    expect(array_keys(previewMenu(previewTargetPerson())))->toBe(['Entry']);
});

it('opens a lens on its one site at a full address', function (): void {
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'sites' => ['health'], 'label' => 'Clinical provider profile']);
    app(LensPreviewTargets::class)->register();

    expect(previewMenu(previewTargetPerson())['Clinical provider profile'])->toBe('http://health.test/provider/spock');
});

it('opens a lens on many sites at the first site whose gate admits the person, or the first site when none does', function (array $admits, string $expected): void {
    app(PeopleLensRegistry::class)->register('academic', ['template' => 'x', 'route' => 'academic/{slug}', 'gate' => LensGate::class, 'sites' => ['*'], 'label' => 'Academic profile']);
    previewGateAdmits($admits);
    app(LensPreviewTargets::class)->register();

    expect(previewMenu(previewTargetPerson())['Academic profile'])->toBe($expected);
})->with([
    'a department site lists them' => [['cardiology'], 'http://cardiology.test/academic/spock'],
    'the first of two' => [['health', 'cardiology'], 'http://health.test/academic/spock'],
    'none lists them' => [[], 'http://localhost/academic/spock'],
]);

it('runs no gate while the editor opens for a lens on one site', function (): void {
    $gate = Mockery::mock(LensGate::class);
    $gate->shouldNotReceive('passes');

    app()->instance(LensGate::class, $gate);
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'gate' => LensGate::class, 'sites' => ['health']]);
    app(LensPreviewTargets::class)->register();

    previewMenu(previewTargetPerson());
});

it('gives an empty address for a person with no slug', function (): void {
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'sites' => ['health']]);
    $descriptor = app(PeopleLensRegistry::class)->get('provider');
    Assert::assertNotNull($descriptor);
    $person = previewTargetPerson('nobody');
    $person->slug('');

    expect(app(LensPreviewAddress::class)->url($descriptor, $person))->toBe('');
});

it('names the value of a lens handle with a dash or a dot by a safe field name', function (): void {
    app(PeopleLensRegistry::class)->register('clinical-provider.v2', ['template' => 'x', 'route' => 'p/{slug}', 'sites' => ['health']]);
    app(LensPreviewTargets::class)->register();

    expect(previewMenu(previewTargetPerson())['Clinical Provider.v2'])->toBe('http://health.test/p/spock');
});

it("gives a lens target its own computed value, a format that names it, and Statamic's refresh", function (): void {
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'sites' => ['health'], 'label' => 'Clinical provider profile']);
    app(LensPreviewTargets::class)->register();

    $collection = Collection::findByHandle('people');
    Assert::assertNotNull($collection);
    $targets = mustBe(Illuminate\Support\Collection::class, $collection->previewTargets(), 'the targets')->all();

    expect(Collection::getComputedCallbacks('people')->has('lens_preview_url_provider'))->toBeTrue()
        ->and(array_values(array_filter($targets, static fn (mixed $target): bool => \is_array($target) && ($target['label'] ?? null) === 'Clinical provider profile')))
        ->toBe([['label' => 'Clinical provider profile', 'format' => '{lens_preview_url_provider}', 'refresh' => true]]);
});

it('goes on to the next lens after one that is active on no site', function (): void {
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'x', 'route' => 'dormant/{slug}', 'sites' => []]);
    app(PeopleLensRegistry::class)->register('provider', ['template' => 'x', 'route' => 'provider/{slug}', 'sites' => ['health']]);
    app(LensPreviewTargets::class)->register();

    expect(array_keys(previewMenu(previewTargetPerson())))->toBe(['Entry', 'Provider']);
});

it('gives an empty address for a lens that is active on no site', function (): void {
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'x', 'route' => 'dormant/{slug}', 'sites' => []]);
    $descriptor = app(PeopleLensRegistry::class)->get('dormant');
    Assert::assertNotNull($descriptor);

    expect(app(LensPreviewAddress::class)->url($descriptor, previewTargetPerson()))->toBe('');
});

it('chooses the second of exactly two sites when only its gate admits the person', function (): void {
    app(PeopleLensRegistry::class)->register('pair', ['template' => 'x', 'route' => 'pair/{slug}', 'gate' => LensGate::class, 'sites' => ['health', 'cardiology']]);
    previewGateAdmits(['cardiology']);
    $descriptor = app(PeopleLensRegistry::class)->get('pair');
    Assert::assertNotNull($descriptor);

    expect(app(LensPreviewAddress::class)->url($descriptor, previewTargetPerson()))->toBe('http://cardiology.test/pair/spock');
});

it('gives no address for a person with no usable slug, and joins the site and route with one slash', function (mixed $slug, ?string $expected): void {
    app(PeopleLensRegistry::class)->register('slashed', ['template' => 'x', 'route' => '/slashed/{slug}', 'sites' => ['default']]);
    $descriptor = app(PeopleLensRegistry::class)->get('slashed');
    Assert::assertNotNull($descriptor);

    expect(app(LensSites::class)->address($descriptor, mustBe(Statamic\Sites\Site::class, Site::get('default'), 'the site'), $slug))->toBe($expected);
})->with([
    'a slug' => ['spock', 'http://localhost/slashed/spock'],
    'an empty slug' => ['', null],
    'no slug' => [null, null],
    'not text' => [5, null],
]);

it('ends the full address in a slash when the site enforces trailing slashes', function (): void {
    app(PeopleLensRegistry::class)->register('slashed', ['template' => 'x', 'route' => '/slashed/{slug}', 'sites' => ['default']]);
    $descriptor = app(PeopleLensRegistry::class)->get('slashed');
    Assert::assertNotNull($descriptor);
    URL::enforceTrailingSlashes();

    try {
        $address = app(LensSites::class)->address($descriptor, mustBe(Statamic\Sites\Site::class, Site::get('default'), 'the site'), 'spock');
    } finally {
        URL::enforceTrailingSlashes(false);
    }

    expect($address)->toBe('http://localhost/slashed/spock/');
});
