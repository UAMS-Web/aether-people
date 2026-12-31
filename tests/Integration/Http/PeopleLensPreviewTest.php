<?php

declare(strict_types=1);

use Facades\Statamic\CP\LivePreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\StaticCacheManager;
use UAMSWeb\Aether\People\Http\Controllers\PeopleLensController;
use UAMSWeb\Aether\People\Lenses\LensGate;

covers(PeopleLensController::class);

/**
 * Live Preview of a person through a lens, over a real request (UAMS-Web/aether-people#552): an editor's preview
 * shows the unsaved values and says why a page is not public, and the same address without a token for that person
 * answers as before.
 *
 * @command vendor/bin/pest tests/Integration/Http/PeopleLensPreviewTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('lens-preview');

    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/views');

    $people = Collection::make('people');
    $people->routes('/people/{slug}');
    $people->save();

    Site::setSites([
        'default' => ['name' => 'Main site', 'locale' => 'en_US', 'url' => 'http://localhost/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => 'http://health.test/'],
    ]);

    config()->set('people_lenses.lenses', [
        'probe' => ['template' => 'people/probe/preview', 'route' => 'probe/{slug}', 'gate' => LensGate::class, 'sites' => ['*']],
    ]);

    // A value computed from another, so a preview shows what the editor typed
    Collection::computed('people', 'shout', static fn (EntryItem $entry): string => strtoupper(mustBeString($entry->get('title'), 'the title')));

    // The lens route as the provider registers it, for the request tests
    // Bound to each site's host, so Statamic's catch-all, registered first, does not take the request
    foreach (['localhost', 'health.test'] as $host) {
        Route::domain($host)->group(function (): void {
            Route::get('probe/{slug}', PeopleLensController::class)->defaults('lens', 'probe')->middleware('statamic.web');
        });
    }

    Cache::flush();
});

/**
 * Make the gate answer.
 */
function previewGateAnswers(bool $passes): void
{
    $gate = Mockery::mock(LensGate::class);
    $gate->shouldReceive('passes')->andReturn($passes);
    app()->instance(LensGate::class, $gate);
}

/**
 * Persist a `people` entry.
 *
 * @param  array<mixed>  $data
 */
function previewSavedPerson(string $id, array $data = [], bool $published = true): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data(['title' => ucfirst($id), 'job_note' => 'saved note', ...$data]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The token a Live Preview of a copy of this person, with the given unsaved values, would carry.
 *
 * @param  array<string, mixed>  $unsaved
 */
function previewToken(EntryItem $person, array $unsaved): string
{
    $copy = Entry::find($person->id());
    Assert::assertInstanceOf(EntryItem::class, $copy);
    $copy->data(array_merge(mustBe(Illuminate\Support\Collection::class, $copy->data(), 'the entry data')->all(), $unsaved));
    $copy->setSupplement('live_preview', true);

    return mustBeString(LivePreview::tokenize(Str::random(16), $copy)->token(), 'the token');
}

it('shows the unsaved values, including one computed from another, through the lens', function (): void {
    previewGateAnswers(true);
    $person = previewSavedPerson('spock');
    $token = previewToken($person, ['title' => 'Spock Edited', 'job_note' => 'unsaved note']);

    $page = test()->get("http://localhost/probe/spock?token={$token}")->assertOk()->getContent();

    expect($page)->toContain('Spock Edited|unsaved note|SPOCK EDITED')
        ->and($page)->not->toContain('Preview only');
});

it('shows a person without a public page through the lens, with the reason', function (array $data, bool $published, bool $gate, string $reason): void {
    previewGateAnswers($gate);
    $person = previewSavedPerson('spock', $data, $published);
    $token = previewToken($person, []);

    $page = test()->get("http://localhost/probe/spock?token={$token}")->assertOk()->getContent();

    expect($page)->toContain("Preview only. The public does not see this page: {$reason}.")
        ->and($page)->toContain('Spock|saved note|SPOCK');
})->with([
    'unpublished' => [[], false, true, 'Unpublished'],
    'editors only' => [['editors_only' => true], true, true, 'Editors Only'],
    'gate refuses' => [[], true, false, 'Not eligible'],
]);

it('puts the notice at the top of the body, or at the top of a page with no body tag', function (string $template, string $start): void {
    previewGateAnswers(true);
    config()->set('people_lenses.lenses.probe.template', $template);
    $person = previewSavedPerson('spock', [], false);
    $token = previewToken($person, []);

    $page = test()->get("http://localhost/probe/spock?token={$token}")->assertOk()->getContent();

    expect($page)->toStartWith($start ?: 'x')
        ->and($page)->toContain('role="status"')
        ->and($page)->toContain('Preview only. The public does not see this page: Unpublished.</div>')
        ->and($page)->toContain('Spock|saved note|SPOCK');
})->with([
    'a page with a body' => ['people/probe/preview', '<html><body class="lens"><div role="status"'],
    'a page with no body' => ['people/probe/bare', '<div role="status"'],
    'a page with two body tags' => ['people/probe/two-bodies', '<html><body class="first"><div role="status"'],
]);

it('answers 404 for the same address with no token, or a token for another entry, as it does today', function (): void {
    previewGateAnswers(true);
    previewSavedPerson('spock', [], false);
    $other = previewSavedPerson('kirk');
    $otherToken = previewToken($other, []);

    test()->get('http://localhost/probe/spock')->assertNotFound();
    test()->get("http://localhost/probe/spock?token={$otherToken}")->assertNotFound();
    test()->get('http://localhost/probe/spock?token=not-a-token')->assertNotFound();
});

it('previews on a site with another host than the Control Panel', function (): void {
    previewGateAnswers(true);
    $person = previewSavedPerson('spock');
    $token = previewToken($person, ['title' => 'Spock Edited']);
    test()->get("http://health.test/probe/spock?token={$token}")->assertOk()->assertSee('Spock Edited|saved note', false);
});

it('never writes a preview to the page cache', function (): void {
    // Half measure caching, so a page is stored in the application cache; the manager is rebuilt to read it
    config()->set('statamic.static_caching.strategy', 'half');
    config()->set('statamic.static_caching.strategies.half', ['driver' => 'application', 'expiry' => null]);

    app()->forgetInstance(StaticCacheManager::class);
    app()->forgetInstance(Cacher::class);
    previewGateAnswers(true);
    $person = previewSavedPerson('spock');
    $token = previewToken($person, []);
    previewSavedPerson('kirk');

    // The control: the same kind of request without a token is stored, so the check can tell the two apart
    test()->get('http://localhost/probe/kirk')->assertOk();
    test()->get("http://localhost/probe/spock?token={$token}")->assertOk();

    expect(app(Cacher::class)->hasCachedPage(Request::create('http://localhost/probe/kirk')))->toBeTrue()
        ->and(app(Cacher::class)->hasCachedPage(Request::create("http://localhost/probe/spock?token={$token}")))->toBeFalse()
        ->and(app(Cacher::class)->hasCachedPage(Request::create('http://localhost/probe/spock')))->toBeFalse();
});
