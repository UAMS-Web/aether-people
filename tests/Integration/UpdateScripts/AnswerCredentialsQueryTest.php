<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Assert;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\UpdateScripts\AnswerCredentialsQuery;

/**
 * The update script that answers the credentials question for people who already hold credentials
 * (UAMS-Web/uams-statamic#271).
 *
 * @command  vendor/bin/pest tests/Integration/UpdateScripts/AnswerCredentialsQueryTest.php
 */

/**
 * Persist an entry without events, in a collection that is made if it is not there.
 *
 * @param  array<string, mixed>  $data
 */
function credentialsQueryPerson(string $collection, string $id, array $data): void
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
function credentialsQueryData(string $id): array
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
function credentialsQueryRun(): void
{
    new AnswerCredentialsQuery('uams-web/aether-people')->update();
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('answer-credentials-query');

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

it('answers yes for each person who already holds credentials', function (): void {
    $people = PeopleCollection::handle();
    credentialsQueryPerson($people, 'list', ['credentials' => ['md', 'phd'], 'bio' => 'Kept']);
    credentialsQueryPerson($people, 'single', ['credentials' => 'md']);
    credentialsQueryPerson($people, 'blank-answer', ['credentials' => ['md'], 'credentials_query' => null]);

    credentialsQueryRun();

    expect(credentialsQueryData('list'))->toBe(['credentials' => ['md', 'phd'], 'bio' => 'Kept', 'credentials_query' => true])
        ->and(credentialsQueryData('single'))->toBe(['credentials' => 'md', 'credentials_query' => true])
        ->and(credentialsQueryData('blank-answer'))->toEqual(['credentials' => ['md'], 'credentials_query' => true]);
});

it('leaves a person with no credentials unanswered, and a given answer as it is', function (): void {
    $people = PeopleCollection::handle();
    credentialsQueryPerson($people, 'a-none', ['bio' => 'Untouched']);
    credentialsQueryPerson($people, 'b-empty', ['credentials' => []]);
    credentialsQueryPerson($people, 'c-answered', ['credentials' => ['md'], 'credentials_query' => false]);
    credentialsQueryPerson($people, 'd-held', ['credentials' => ['md']]);

    credentialsQueryRun();

    // The last entry shows that the ones before it were passed over, not that the run stopped
    expect(credentialsQueryData('a-none'))->toBe(['bio' => 'Untouched'])
        ->and(credentialsQueryData('b-empty'))->not->toHaveKey('credentials_query')
        ->and(credentialsQueryData('c-answered')['credentials_query'])->toBeFalse()
        ->and(credentialsQueryData('d-held')['credentials_query'])->toBeTrue();
});

it('leaves an entry in another collection as it is', function (): void {
    credentialsQueryPerson('organizations', 'unit', ['credentials' => ['md']]);

    credentialsQueryRun();

    expect(credentialsQueryData('unit'))->toBe(['credentials' => ['md']]);
});

it('changes nothing on a second run', function (): void {
    credentialsQueryPerson(PeopleCollection::handle(), 'held', ['credentials' => ['md']]);

    credentialsQueryRun();
    $first = credentialsQueryData('held');
    credentialsQueryRun();

    expect(credentialsQueryData('held'))->toBe($first)
        ->and($first)->toBe(['credentials' => ['md'], 'credentials_query' => true]);
});

it('saves without events, since the answer changes nothing a listener refreshes', function (): void {
    credentialsQueryPerson(PeopleCollection::handle(), 'held', ['credentials' => ['md']]);

    Event::fake([EntrySaving::class, EntrySaved::class]);

    credentialsQueryRun();

    Event::assertNotDispatched(EntrySaving::class);
    Event::assertNotDispatched(EntrySaved::class);
});

it('runs on every update and is registered with Statamic', function (): void {
    $script = new AnswerCredentialsQuery('uams-web/aether-people');

    expect($script->shouldUpdate('1.0.0', '0.9.0'))->toBeTrue()
        ->and(app('statamic.update-scripts')->contains(
            fn (array $registered): bool => $registered['class'] === AnswerCredentialsQuery::class && $registered['package'] === 'uams-web/aether-people'
        ))->toBeTrue();
});
