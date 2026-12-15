<?php

declare(strict_types=1);

use Statamic\Addons\Manifest;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\People\Tests\TestCase;

/**
 * The directories each parallel test worker writes to are its own
 * (UAMS-Web/aether-people#149), and so is the add-on manifest each
 * reads (UAMS-Web/aether-people#340).
 *
 * @command vendor/bin/pest --parallel tests/Integration/ParallelWorkerPathsTest.php
 */
it('names a search index directory per worker token', function (mixed $token, ?string $expected): void {
    expect(TestCase::searchIndexPath($token))->toBe($expected === null ? null : storage_path($expected));
})->with([
    'string token' => ['3', 'statamic/search-3'],
    'integer token' => [7, 'statamic/search-7'],
    'no token' => [null, null],
    'unusable token' => [['3'], null],
]);

it('points the local search index at the worker directory the token names', function (): void {
    $expected = TestCase::searchIndexPath($_SERVER['TEST_TOKEN'] ?? null);

    // Outside a parallel run there is no token, and Statamic's own directory stands
    expect(config('statamic.search.drivers.local.path'))->toBe($expected ?? storage_path('statamic/search'));
});

it('writes the search index of a saved entry under the configured directory', function (): void {
    Collection::make('probe_people')->save();
    $entry = mustBe(EntryInstance::class, Entry::make(), 'an entry');
    $entry->collection('probe_people');
    $entry->slug('probe-person');
    $entry->data(['title' => 'Probe Person']);
    $entry->save();

    $path = config('statamic.search.drivers.local.path');

    expect($path)->toBeString()
        ->and(is_dir(mustBeString($path, 'search path')))->toBeTrue();
});

it('names an add-on manifest per worker token', function (mixed $token, ?string $expected): void {
    expect(TestCase::addonsCachePath($token))->toBe($expected);
})->with([
    'string token' => ['3', 'bootstrap/cache/test_3_addons.php'],
    'integer token' => [7, 'bootstrap/cache/test_7_addons.php'],
    'no token' => [null, null],
    'unusable token' => [['3'], null],
]);

it("boots Statamic on the worker's own add-on manifest (#340)", function (): void {
    // Boot again from a clean variable, as the first test in a worker does
    unset($_SERVER['STATAMIC_ADDONS_CACHE']);
    $this->refreshApplication();

    // In a parallel run the worker's own file, and Statamic's usual one in a serial run
    $expected = TestCase::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null) ?? 'bootstrap/cache/addons.php';

    expect(app(Manifest::class)->manifestPath)->toBe(app()->basePath($expected));
});
