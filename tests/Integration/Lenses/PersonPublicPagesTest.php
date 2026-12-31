<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\People\Http\Controllers\PeopleLensController;
use UAMSWeb\Aether\People\Lenses\LensDescriptor;
use UAMSWeb\Aether\People\Lenses\LensGate;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Lenses\PersonPublicPages;
use UAMSWeb\Aether\People\Lenses\PublicPageAvailability;
use UAMSWeb\Aether\People\Support\PersonVisibility;

covers(PersonPublicPages::class, PublicPageAvailability::class, LensDescriptor::class, PeopleLensRegistry::class, PersonVisibility::class);

/**
 * The rows of the Public pages field (UAMS-Web/aether-people#551): one per page, from the lens registry, answered
 * by the test the lens route itself applies.
 *
 * @command vendor/bin/pest tests/Integration/Lenses/PersonPublicPagesTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/views');
    Collection::make('probe_people')->save();
    config()->set('people_lenses.lenses', []);
    Site::setSites(['default' => ['name' => 'Main site', 'locale' => 'en_US', 'url' => 'http://localhost/']]);
});

/**
 * A `people`-like entry, in a collection with no route, with the given status and data.
 *
 * @param  array<mixed>  $data
 */
function publicPagesPerson(array $data = [], bool $published = true): Entry
{
    $entry = new Entry;
    $entry->collection('probe_people');
    $entry->id('p1');
    $entry->slug('spock');
    $entry->locale('default');
    $entry->published($published);
    $entry->data(['title' => 'Spock'] + $data);

    return $entry;
}

/**
 * Make a gate class answer for named sites.
 *
 * @param  array<string, bool>  $bySite  Site handle to answer; a site not listed refuses
 */
function publicPagesGate(array $bySite): void
{
    $gate = Mockery::mock(LensGate::class);
    $gate->shouldReceive('passes')->andReturnUsing(static fn (Entry $person, Statamic\Sites\Site $site): bool => $bySite[mustBeString($site->handle(), 'the site handle')] ?? false);
    app()->instance(LensGate::class, $gate);
}

/**
 * Two sites, so a lens active on both has a page on each.
 */
function publicPagesTwoSites(): void
{
    Site::setSites([
        'default' => ['name' => 'Main site', 'locale' => 'en_US', 'url' => 'http://localhost/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => 'http://localhost/health/'],
    ]);
}

/**
 * @return array<string, array{handle: string, name: string, links: list<array{site: string, url: string}>, reason: string|null}>
 */
function publicPagesRowsByHandle(Entry $person): array
{
    $rows = [];

    foreach (app(PersonPublicPages::class)->rows($person) as $row) {
        $rows[$row['handle']] = $row;
    }

    return $rows;
}

it('lists the general profile first, then one row per lens in the registry', function (): void {
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*'], 'label' => 'Probe profile'],
    ]);
    publicPagesGate(['default' => true]);

    $rows = app(PersonPublicPages::class)->rows(publicPagesPerson());

    expect(array_column($rows, 'handle'))->toBe(['profile', 'probe'])
        ->and($rows[1]['name'])->toBe('Probe profile')
        ->and($rows[1]['reason'])->toBeNull()
        ->and($rows[1]['links'])->toBe([['site' => 'Main site', 'url' => 'http://localhost/probe/spock']]);
});

it('shows a lens another add-on registers, with no other change', function (): void {
    app(PeopleLensRegistry::class)->register('late', ['template' => 'people/probe/show', 'route' => 'late/{slug}', 'gate' => null]);

    $rows = publicPagesRowsByHandle(publicPagesPerson());

    expect($rows)->toHaveKey('late')
        ->and($rows['late']['name'])->toBe('Late')
        ->and($rows['late']['links'][0]['url'])->toBe('http://localhost/late/spock');
});

it('leaves out a lens that is active on no site', function (): void {
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'people/probe/show', 'route' => 'dormant/{slug}', 'sites' => []]);
    app(PeopleLensRegistry::class)->register('elsewhere', ['template' => 'people/probe/show', 'route' => 'elsewhere/{slug}', 'sites' => ['nowhere']]);

    expect(array_keys(publicPagesRowsByHandle(publicPagesPerson())))->toBe(['profile']);
});

it('gives one link per site, named by site, and asks the gate for each site', function (): void {
    publicPagesTwoSites();
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*']],
    ]);
    publicPagesGate(['default' => true, 'health' => true]);

    $row = publicPagesRowsByHandle(publicPagesPerson())['probe'];

    expect($row['links'])->toBe([
        ['site' => 'Main site', 'url' => 'http://localhost/probe/spock'],
        ['site' => 'Health', 'url' => 'http://localhost/health/probe/spock'],
    ]);
});

it('links only the sites whose gate admits the person', function (): void {
    publicPagesTwoSites();
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*']],
    ]);
    publicPagesGate(['health' => true]);

    $row = publicPagesRowsByHandle(publicPagesPerson())['probe'];

    expect($row['links'])->toBe([['site' => 'Health', 'url' => 'http://localhost/health/probe/spock']]);
});

it('says Not eligible, with no link, when no gate admits the person', function (): void {
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*']],
    ]);
    publicPagesGate([]);

    $row = publicPagesRowsByHandle(publicPagesPerson())['probe'];

    expect($row['links'])->toBe([])
        ->and($row['reason'])->toBe('Not eligible');
});

it('gives the reason and no link on every row for a person without a public page', function (bool $published, array $data, string $reason): void {
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => null, 'sites' => ['*']],
    ]);

    $rows = app(PersonPublicPages::class)->rows(publicPagesPerson($data, $published));

    expect($rows)->toHaveCount(2);

    foreach ($rows as $row) {
        expect($row['links'])->toBe([])
            ->and($row['reason'])->toBe($reason);
    }
})->with([
    'unpublished' => [false, [], 'Unpublished'],
    'editors only' => [true, ['editors_only' => true], 'Editors Only'],
    'password protected' => [true, ['password_protected' => true], 'Password protected'],
    'listed' => [true, ['visibility_level' => 'listed'], 'Public visibility is Listed'],
    'references only' => [true, ['visibility_level' => 'references'], 'Public visibility is References only'],
    'withheld' => [true, ['visibility_level' => 'withheld'], 'Public visibility is Withheld'],
]);

it('answers the same as the lens route for every case it describes', function (bool $published, array $data, bool $gatePasses): void {
    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/show', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*']],
    ]);
    publicPagesGate(['default' => $gatePasses]);
    $person = publicPagesPerson($data, $published);

    // The route's answer: a rendered page, or the front end's 404
    $query = Mockery::mock();
    $query->shouldReceive('where')->andReturnSelf();
    $query->shouldReceive('first')->andReturn($person);
    EntryFacade::partialMock()->shouldReceive('query')->andReturn($query);
    $request = Request::create('http://localhost/probe/spock');
    $route = new Route('GET', 'probe/{slug}', []);
    $route->defaults('lens', 'probe');
    // Bound, as the router leaves a matched route: only a bound route takes parameters
    $route->bind($request);

    $request->setRouteResolver(static fn (): Route => $route);

    try {
        $rendered = app(PeopleLensController::class)($request, 'spock') instanceof Response;
    } catch (NotFoundHttpException) {
        $rendered = false;
    }

    $row = publicPagesRowsByHandle($person)['probe'];

    expect($row['links'] !== [])->toBe($rendered);
})->with([
    'published and admitted' => [true, [], true],
    'published, gate refuses' => [true, [], false],
    'unpublished' => [false, [], true],
    'editors only' => [true, ['editors_only' => true], true],
    'password protected' => [true, ['password_protected' => true], true],
    'full' => [true, ['visibility_level' => 'full'], true],
    'listed' => [true, ['visibility_level' => 'listed'], true],
    'references only' => [true, ['visibility_level' => 'references'], true],
    'withheld' => [true, ['visibility_level' => 'withheld'], true],
]);

it('names a lens from its label, or from its handle when it has none', function (?string $label, string $expected): void {
    $descriptor = new LensDescriptor('clinical_provider', 'people/x', null, 'x/{slug}', ['*'], $label);

    expect($descriptor->displayName())->toBe($expected);
})->with([
    'a label' => ['Clinical provider profile', 'Clinical provider profile'],
    'no label' => [null, 'Clinical Provider'],
]);

it('reads a lens label from the registry, and treats a blank or non-string one as none', function (mixed $label, ?string $expected): void {
    app(PeopleLensRegistry::class)->register('probe', ['template' => 'people/x', 'route' => 'x/{slug}', 'label' => $label]);

    $descriptor = app(PeopleLensRegistry::class)->get('probe');

    expect(mustBe(LensDescriptor::class, $descriptor, 'the registered lens')->label)->toBe($expected);
})->with([
    'a label' => ['Probe', 'Probe'],
    'padded' => ['  Probe  ', 'Probe'],
    'blank' => ['   ', null],
    'empty' => ['', null],
    'not a string' => [['Probe'], null],
    'absent' => [null, null],
]);

it('names every visibility level', function (): void {
    expect(array_map(static fn (PersonVisibility $level): string => $level->label(), PersonVisibility::cases()))
        ->toBe(['Full', 'Listed', 'References only', 'Withheld']);
});

it('links the general profile at the entry address, named by its site', function (): void {
    $collection = Collection::make('probe_people');
    $collection->routes('/people/{slug}');
    $collection->save();

    $row = publicPagesRowsByHandle(publicPagesPerson())['profile'];

    expect($row['links'])->toBe([['site' => 'Main site', 'url' => 'http://localhost/people/spock']])
        ->and($row['reason'])->toBeNull();
});

it('says No address for the general profile of an entry whose collection has no route', function (): void {
    $row = publicPagesRowsByHandle(publicPagesPerson())['profile'];

    expect($row['links'])->toBe([])
        ->and($row['reason'])->toBe('No address');
});

it('names a link by the site handle when the site has no name', function (): void {
    $collection = Collection::make('probe_people');
    $collection->routes('/people/{slug}');
    $collection->save();
    Site::setSites(['default' => ['name' => '', 'locale' => 'en_US', 'url' => 'http://localhost/']]);

    expect(publicPagesRowsByHandle(publicPagesPerson())['profile']['links'][0]['site'])->toBe('default');
});

it('goes on to the next lens after one that is active on no site', function (): void {
    app(PeopleLensRegistry::class)->register('dormant', ['template' => 'people/probe/show', 'route' => 'dormant/{slug}', 'sites' => []]);
    app(PeopleLensRegistry::class)->register('active', ['template' => 'people/probe/show', 'route' => 'active/{slug}', 'sites' => ['*']]);

    expect(array_keys(publicPagesRowsByHandle(publicPagesPerson())))->toBe(['profile', 'active']);
});
