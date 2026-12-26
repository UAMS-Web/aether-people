<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\UpdateScripts\MoveProfilePageQueryToVisibilityLevel;

/**
 * The update script that moves each entry's old profile-page answer into the visibility level
 * (UAMS-Web/aether-people#468).
 *
 * @command  vendor/bin/pest tests/Integration/UpdateScripts/MoveProfilePageQueryToVisibilityLevelTest.php
 */

/**
 * Persist an entry without events, in a collection that is made if it is not there.
 *
 * @param  array<string, mixed>  $data
 */
function moveVisibilityPerson(string $collection, string $id, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * The stored data of an entry, read back from the repository.
 *
 * @return array<array-key, mixed>
 */
function moveVisibilityData(string $id): array
{
    // Read the file, not the instance the Stache kept in memory
    Stache::clear();

    $entry = Entry::find($id);
    Assert::assertInstanceOf(Statamic\Entries\Entry::class, $entry);

    /** @var Collection<array-key, mixed> $data */
    $data = $entry->data();

    // The file also records which blueprint the entry uses, which is not what the script handles
    return $data->except('blueprint')->all();
}

/**
 * Run the script as `updates:run` does.
 */
function moveVisibilityRun(): void
{
    new MoveProfilePageQueryToVisibilityLevel('uams-web/aether-people')->update();
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('move-visibility-level');

    /** @var Collection<string, Statamic\Sites\Site> $allSites */
    $allSites = Site::all();
    $siteHandles = $allSites->map(fn ($site) => $site->handle())->values()->all();

    foreach ([PeopleCollection::handle(), 'organizations'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title(ucfirst($handle));
        $collection->sites($siteHandles);
        $collection->save();
    }
});

it('moves each answer into the level and drops the old field', function (): void {
    $people = PeopleCollection::handle();
    // First, so a loop that stops at an entry with nothing to move is caught by the entries after it
    moveVisibilityPerson($people, 'a-untouched', ['bio' => 'Untouched']);
    moveVisibilityPerson($people, 'no-page', ['profile_page_query' => false, 'bio' => 'Kept']);
    moveVisibilityPerson($people, 'page', ['profile_page_query' => true]);
    moveVisibilityPerson($people, 'blank', ['profile_page_query' => null]);
    moveVisibilityPerson($people, 'chose', ['profile_page_query' => false, 'visibility_level' => 'withheld']);

    moveVisibilityRun();

    expect(moveVisibilityData('no-page'))->toBe(['bio' => 'Kept', 'visibility_level' => 'listed'])
        ->and(moveVisibilityData('page'))->toBe(['visibility_level' => 'full'])
        ->and(moveVisibilityData('blank'))->toBe(['visibility_level' => 'full'])
        ->and(moveVisibilityData('chose'))->toBe(['visibility_level' => 'withheld'])
        ->and(moveVisibilityData('a-untouched'))->toBe(['bio' => 'Untouched']);
});

it('leaves an entry in another collection as it is', function (): void {
    moveVisibilityPerson('organizations', 'unit', ['profile_page_query' => false]);

    moveVisibilityRun();

    expect(moveVisibilityData('unit'))->toBe(['profile_page_query' => false]);
});

it('changes nothing on a second run', function (): void {
    moveVisibilityPerson(PeopleCollection::handle(), 'no-page', ['profile_page_query' => false]);

    moveVisibilityRun();
    $first = moveVisibilityData('no-page');
    moveVisibilityRun();

    expect(moveVisibilityData('no-page'))->toBe($first)->toBe(['visibility_level' => 'listed']);
});

it('runs on every update', function (): void {
    expect(new MoveProfilePageQueryToVisibilityLevel('uams-web/aether-people')->shouldUpdate('1.0.0', '0.9.0'))->toBeTrue();
});
