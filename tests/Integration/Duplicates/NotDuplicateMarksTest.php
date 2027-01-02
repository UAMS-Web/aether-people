<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert;
use Statamic\Events\EntryDeleted;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Duplicates\DuplicatePersonCluster;
use UAMSWeb\Aether\People\Duplicates\ForgetNotDuplicateMarks;
use UAMSWeb\Aether\People\Duplicates\NotDuplicateMarks;
use UAMSWeb\Aether\People\Duplicates\PeopleDuplicateDetector;
use UAMSWeb\Aether\People\Duplicates\PeopleIdentifierComparison;
use UAMSWeb\Aether\People\ServiceProvider;

covers(ForgetNotDuplicateMarks::class, NotDuplicateMarks::class, PeopleIdentifierComparison::class, PeopleDuplicateDetector::class, ServiceProvider::class);

/**
 * Coverage for {@see NotDuplicateMarks} (UAMS-Web/aether-people#548): where a mark is kept, how the detector reads it,
 * and what a deletion or a merge does to it.
 *
 * @command  vendor/bin/pest tests/Integration/Duplicates/NotDuplicateMarksTest.php
 */

/**
 * Persist a person, bypassing save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function ndmPerson(string $id, array $data = []): Statamic\Entries\Entry
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection(PeopleDuplicateDetector::peopleCollection());
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data(['person_name' => ['first_name' => ['text' => 'Ana'], 'last_name' => ['text' => 'Rivera']], ...$data]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The person with the id.
 */
function ndmEntry(string $id): Statamic\Entries\Entry
{
    $entry = Entry::find($id);
    Assert::assertInstanceOf(Statamic\Entries\Entry::class, $entry);

    return $entry;
}

/**
 * The marks held in a person's data.
 *
 * @return list<array{with: string, by: string|null, at: string, shared: array<string, string>}>
 */
function ndmMarksOf(string $id): array
{
    return NotDuplicateMarks::fromData(ndmEntry($id)->get(NotDuplicateMarks::KEY));
}

/**
 * The ids of every cluster the detector lists, each sorted.
 *
 * @return list<list<string>>
 */
function ndmClusters(): array
{
    $clusters = array_map(function (DuplicatePersonCluster $cluster): array {
        $ids = $cluster->entryIds;
        sort($ids);

        return $ids;
    }, (new PeopleDuplicateDetector)->detect());
    sort($clusters);

    return $clusters;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('not-duplicate-marks');

    /** @var Collection<array-key, Statamic\Sites\Site> $sites */
    $sites = Site::all();

    /** @var Statamic\Entries\Collection $collection */
    /** @var Statamic\Entries\Collection $collection */
    $collection = CollectionFacade::make(PeopleDuplicateDetector::peopleCollection());
    $collection->title('People');
    $collection->sites($sites->map(fn (Statamic\Sites\Site $site) => $site->handle())->values()->all());
    $collection->routes('/people/{slug}');
    $collection->save();

    $this->travelTo(now()->setDate(2026, 12, 30)->setTime(9, 0));
});

it('keeps a mark in the data of the entry with the lower id, with who and when', function (): void {
    ndmPerson('b');
    ndmPerson('a');

    expect((new NotDuplicateMarks)->mark('b', 'a', 'user-1'))->toBeTrue()
        ->and(ndmMarksOf('a'))->toBe([['with' => 'b', 'by' => 'user-1', 'at' => '2026-12-30T09:00:00+00:00', 'shared' => []]])
        ->and(ndmMarksOf('b'))->toBe([]);
});

it('records the identifiers the two shared when they were marked', function (): void {
    ndmPerson('a', ['npi' => '1000000001', 'epic_ser_id' => '7']);
    ndmPerson('b', ['npi' => '1000000001', 'epic_ser_id' => '8']);

    (new NotDuplicateMarks)->mark('a', 'b', null);

    expect(ndmMarksOf('a')[0]['shared'])->toBe(['npi' => '1000000001'])
        ->and(ndmMarksOf('a')[0]['by'])->toBeNull();
});

it('marks a pair once, and refuses a missing entry, the same entry twice and an entry outside the collection', function (): void {
    ndmPerson('a');
    ndmPerson('b');

    CollectionFacade::make('pages')->save();

    /** @var Statamic\Entries\Entry $other */
    $other = Entry::make();
    $other->collection('pages');
    $other->id('z');
    $other->saveQuietly();

    $marks = new NotDuplicateMarks;

    expect($marks->mark('a', 'b', null))->toBeTrue()
        ->and($marks->mark('b', 'a', null))->toBeFalse()
        ->and($marks->mark('a', 'missing', null))->toBeFalse()
        ->and($marks->mark('missing', 'a', null))->toBeFalse()
        ->and($marks->mark('a', 'a', null))->toBeFalse()
        ->and($marks->mark('a', 'z', null))->toBeFalse()
        ->and(ndmMarksOf('a'))->toHaveCount(1);
});

it('keeps a marked pair out of the list, and lists it again when it is put back', function (): void {
    ndmPerson('a');
    ndmPerson('b');

    expect(ndmClusters())->toBe([['a', 'b']]);

    (new NotDuplicateMarks)->mark('a', 'b', null);

    expect(ndmClusters())->toBe([])
        ->and((new NotDuplicateMarks)->unmark('b', 'a'))->toBeTrue()
        ->and(ndmClusters())->toBe([['a', 'b']])
        ->and((new NotDuplicateMarks)->unmark('a', 'b'))->toBeFalse()
        ->and((new NotDuplicateMarks)->unmark('missing', 'b'))->toBeFalse()
        ->and(ndmEntry('a')->has(NotDuplicateMarks::KEY))->toBeFalse();
});

it('leaves the other pairs of a group listed when one pair is marked', function (): void {
    ndmPerson('a');
    ndmPerson('b');
    ndmPerson('c');

    (new NotDuplicateMarks)->mark('a', 'b', null);

    expect(ndmClusters())->toBe([['a', 'b', 'c']]);

    (new NotDuplicateMarks)->mark('a', 'c', null);
    (new NotDuplicateMarks)->mark('b', 'c', null);

    expect(ndmClusters())->toBe([]);
});

it('lists a new entry that matches one of a marked pair with that one', function (): void {
    ndmPerson('a', ['email' => 'a@example.org']);
    ndmPerson('b');

    (new NotDuplicateMarks)->mark('a', 'b', null);
    ndmPerson('c', ['email' => 'a@example.org', 'person_name' => ['first_name' => ['text' => 'Zed'], 'last_name' => ['text' => 'Zane']]]);

    expect(ndmClusters())->toBe([['a', 'c']]);
});

it('lists a marked pair again, with a note, when it comes to share an identifier it did not share when marked', function (): void {
    ndmPerson('a', ['npi' => '1000000001']);
    ndmPerson('b');

    (new NotDuplicateMarks)->mark('a', 'b', null);

    expect(ndmClusters())->toBe([]);

    $entry = ndmEntry('b');
    $entry->set('npi', '1000000001');
    $entry->saveQuietly();

    $clusters = (new PeopleDuplicateDetector)->detect();

    expect($clusters)->toHaveCount(1)
        ->and($clusters[0]->notes)->toBe(['Marked as not duplicates before, but now share the NPI']);
});

it('keeps hiding a marked pair that shared an identifier when it was marked', function (): void {
    ndmPerson('a', ['npi' => '1000000001']);
    ndmPerson('b', ['npi' => '1000000001']);

    (new NotDuplicateMarks)->mark('a', 'b', null);

    expect(ndmClusters())->toBe([]);

    $entry = ndmEntry('b');
    $entry->set('epic_ser_id', '9');
    $entry->saveQuietly();

    expect(ndmClusters())->toBe([]);
});

it('adds the disagreement note to the note of a marked pair that comes back', function (): void {
    ndmPerson('a', ['npi' => '1000000001', 'uams_workday_id' => ['workday_employee_id' => '10']]);
    ndmPerson('b', ['uams_workday_id' => ['workday_employee_id' => '20']]);

    (new NotDuplicateMarks)->mark('a', 'b', null);

    $entry = ndmEntry('b');
    $entry->set('npi', '1000000001');
    $entry->saveQuietly();

    $clusters = (new PeopleDuplicateDetector)->detect();

    expect($clusters[0]->notes)->toBe(['Marked as not duplicates before, but now share the NPI. Same NPI, but different Workday employee ID']);
});

it('lists every marked pair with who and when, oldest first', function (): void {
    ndmPerson('a');
    ndmPerson('b');
    ndmPerson('c');

    $marks = new NotDuplicateMarks;
    $marks->mark('b', 'c', 'u2');
    $this->travel(1)->hours();
    $marks->mark('a', 'b', 'u1');

    expect($marks->all())->toBe([
        ['a' => 'b', 'b' => 'c', 'by' => 'u2', 'at' => '2026-12-30T09:00:00+00:00'],
        ['a' => 'a', 'b' => 'b', 'by' => 'u1', 'at' => '2026-12-30T10:00:00+00:00'],
    ]);
});

it('removes every mark that names a deleted entry, and the marks the entry held', function (): void {
    ndmPerson('a');
    ndmPerson('b');
    ndmPerson('c');
    ndmPerson('d');

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', null);
    $marks->mark('b', 'c', null);
    $marks->mark('a', 'c', null);
    $marks->mark('b', 'd', null);

    $marks->forgetEntry('b');

    expect(array_column(ndmMarksOf('a'), 'with'))->toBe(['c'])
        ->and(ndmMarksOf('b'))->toBe([])
        ->and(ndmMarksOf('c'))->toBe([]);

    expect(array_map(static fn (array $pair): array => [$pair['a'], $pair['b']], $marks->all()))->toBe([['a', 'c']]);
});

it('gives the marks of a retired entry to the survivor, dropping a pair that would name one entry twice', function (): void {
    foreach (['a', 'b', 'c', 'd'] as $id) {
        ndmPerson($id);
    }

    $marks = new NotDuplicateMarks;
    // The retired entry is c: it holds one mark (with d), is named by two (a and survivor b)
    $marks->mark('a', 'c', 'u1');
    $marks->mark('b', 'c', 'u2');
    $marks->mark('c', 'd', 'u3');

    $marks->moveEntry('c', 'b');

    $pairs = array_map(static fn (array $pair): array => [$pair['a'], $pair['b'], $pair['by']], $marks->all());
    sort($pairs);

    expect($pairs)->toBe([['a', 'b', 'u1'], ['b', 'd', 'u3']]);
});

it('does not give a survivor a mark it already holds', function (): void {
    foreach (['a', 'b', 'c'] as $id) {
        ndmPerson($id);
    }

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', 'u1');
    $marks->mark('a', 'c', 'u2');

    $marks->moveEntry('c', 'b');

    expect(array_map(static fn (array $pair): array => [$pair['a'], $pair['b'], $pair['by']], $marks->all()))->toBe([['a', 'b', 'u1']]);
});

it('reads only well formed marks out of the data', function (): void {
    expect(NotDuplicateMarks::fromData('x'))->toBe([])
        ->and(NotDuplicateMarks::fromData(null))->toBe([])
        ->and(NotDuplicateMarks::fromData([
            'junk',
            ['with' => ''],
            ['with' => 7],
            ['with' => 'ok', 'by' => 5, 'at' => 5, 'shared' => 'x'],
            ['with' => 'full', 'by' => 'u', 'at' => 't', 'shared' => ['npi' => '1', 'n' => 2, 3 => 'x']],
        ]))->toBe([
            ['with' => 'ok', 'by' => null, 'at' => '', 'shared' => []],
            ['with' => 'full', 'by' => 'u', 'at' => 't', 'shared' => ['npi' => '1']],
        ]);
});

it('survives a save that merges in the fields of the Control Panel form', function (): void {
    ndmPerson('a', ['npi' => '1000000001']);
    ndmPerson('b');

    (new NotDuplicateMarks)->mark('a', 'b', null);

    $entry = ndmEntry('a');
    $entry->merge(['npi' => '1000000002', 'title' => 'Ana']);
    $entry->saveQuietly();

    expect(ndmMarksOf('a'))->toHaveCount(1);
});

it('drops the marks that name a person when their entry is deleted through Statamic', function (): void {
    ndmPerson('a');
    ndmPerson('b');
    ndmPerson('c');

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', null);
    $marks->mark('a', 'c', null);

    ndmEntry('b')->delete();

    expect(array_column(ndmMarksOf('a'), 'with'))->toBe(['c']);
});

it('leaves marks alone when an entry outside the people collection is deleted', function (): void {
    ndmPerson('a', [NotDuplicateMarks::KEY => [['with' => 'page-1', 'by' => null, 'at' => 't', 'shared' => []]]]);

    CollectionFacade::make('pages')->save();
    /** @var Statamic\Entries\Entry $page */
    $page = Entry::make();
    $page->collection('pages');
    $page->id('page-1');
    $page->saveQuietly();

    app(ForgetNotDuplicateMarks::class)->handle(new EntryDeleted($page));

    expect(ndmMarksOf('a'))->toHaveCount(1);
});

it('marks an overruled pair again once it has come to share another identifier, replacing the old mark', function (): void {
    ndmPerson('a', ['npi' => '1000000001']);
    ndmPerson('b');

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', 'u1');

    $entry = ndmEntry('b');
    $entry->set('npi', '1000000001');
    $entry->saveQuietly();

    expect($marks->mark('a', 'b', 'u2'))->toBeTrue()
        ->and(ndmMarksOf('a'))->toBe([['with' => 'b', 'by' => 'u2', 'at' => '2026-12-30T09:00:00+00:00', 'shared' => ['npi' => '1000000001']]])
        ->and(ndmClusters())->toBe([])
        ->and($marks->mark('a', 'b', 'u3'))->toBeFalse();
});

it('says whether any pair of a set of entries is still allowed', function (): void {
    foreach (['a', 'b', 'c'] as $id) {
        ndmPerson($id);
    }

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', null);
    $marks->mark('a', 'c', null);

    $entries = fn (): array => array_map(ndmEntry(...), ['a', 'b', 'c']);

    expect(PeopleIdentifierComparison::forEntries($entries())->hasAllowedPair(['a', 'b', 'c']))->toBeTrue();

    $marks->mark('b', 'c', null);

    expect(PeopleIdentifierComparison::forEntries($entries())->hasAllowedPair(['a', 'b', 'c']))->toBeFalse()
        ->and(PeopleIdentifierComparison::forEntries($entries())->hasAllowedPair(['a']))->toBeFalse();
});

it('does not mark a pair again when its data lists the shared identifiers in another order', function (): void {
    ndmPerson('a', ['npi' => '1000000001', 'epic_ser_id' => '7']);
    ndmPerson('b', ['npi' => '1000000001', 'epic_ser_id' => '7']);

    $marks = new NotDuplicateMarks;

    expect($marks->mark('a', 'b', 'u1'))->toBeTrue();

    $entry = ndmEntry('a');
    $entry->remove('epic_ser_id');
    $entry->remove('npi');
    $entry->set('epic_ser_id', '7');
    $entry->set('npi', '1000000001');
    $entry->saveQuietly();

    expect($marks->mark('a', 'b', 'u2'))->toBeFalse()
        ->and(ndmMarksOf('a')[0]['by'])->toBe('u1')
        ->and(array_keys(ndmMarksOf('a')[0]['shared']))->toBe(['epic_ser_id', 'npi']);
});

/**
 * The raw value an entry holds under the marks key, as it is read from the store.
 */
function ndmRawMarks(string $id): mixed
{
    return ndmEntry($id)->get(NotDuplicateMarks::KEY);
}

it('names a signed-in user by the identifier, as text, and nobody else', function (): void {
    $user = new class implements Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): int
        {
            return 42;
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): string
        {
            return '';
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return 'remember_token';
        }
    };

    expect(NotDuplicateMarks::userIdOf($user))->toBe('42')
        ->and(NotDuplicateMarks::userIdOf(null))->toBeNull()
        ->and(NotDuplicateMarks::userIdOf('42'))->toBeNull();
});

it('refuses a pair when either entry is missing, whichever way round the ids sort', function (): void {
    ndmPerson('b');

    $marks = new NotDuplicateMarks;

    expect($marks->mark('0-ghost', 'b', null))->toBeFalse()
        ->and($marks->mark('b', 'z-ghost', null))->toBeFalse()
        ->and($marks->wouldMark('0-ghost', 'b'))->toBeFalse()
        ->and($marks->unmark('0-ghost', 'b'))->toBeFalse()
        ->and($marks->knows('0-ghost'))->toBeFalse()
        ->and($marks->all())->toBe([]);
});

it('keeps the marks it writes as a list, whichever mark is taken out', function (): void {
    foreach (['a', 'b', 'c', 'd'] as $id) {
        ndmPerson($id);
    }

    $marks = new NotDuplicateMarks;
    $marks->mark('a', 'b', null);
    $marks->mark('a', 'c', null);
    $marks->mark('a', 'd', null);

    $marks->unmark('a', 'b');

    $raw = ndmRawMarks('a');
    expect($raw)->toBeArray()
        ->and(array_is_list((array) $raw))->toBeTrue()
        ->and(array_column((array) $raw, 'with'))->toBe(['c', 'd']);

    $marks->forgetEntry('c');

    $raw = ndmRawMarks('a');
    expect(array_is_list((array) $raw))->toBeTrue()
        ->and(array_column((array) $raw, 'with'))->toBe(['d']);
});

it('saves a mark to the store, so a later read finds it', function (): void {
    ndmPerson('a');
    ndmPerson('b');

    (new NotDuplicateMarks)->mark('a', 'b', 'user-1');

    Stache::clear();

    expect(array_map(static fn (array $pair): array => [$pair['a'], $pair['b'], $pair['by']], (new NotDuplicateMarks)->all()))->toBe([['a', 'b', 'user-1']]);

    (new NotDuplicateMarks)->unmark('a', 'b');

    Stache::clear();

    expect((new NotDuplicateMarks)->all())->toBe([]);
});

it('reads marks only from the people collection', function (): void {
    ndmPerson('a');

    CollectionFacade::make('pages')->save();
    /** @var Statamic\Entries\Entry $page */
    $page = Entry::make();
    $page->collection('pages');
    $page->id('page-1');
    $page->data([NotDuplicateMarks::KEY => [['with' => 'a', 'by' => null, 'at' => 't', 'shared' => []]]]);
    $page->saveQuietly();

    expect((new NotDuplicateMarks)->all())->toBe([]);
});

it('moves a mark to the survivor only when the other entry is a person, and the survivor exists', function (): void {
    foreach (['a', 'b', 'd'] as $id) {
        ndmPerson($id);
    }

    // The retired entry holds a mark with an entry that does not exist, written into its data
    $retired = ndmEntry('a');
    $retired->set(NotDuplicateMarks::KEY, [['with' => 'ghost', 'by' => null, 'at' => 't', 'shared' => []]]);
    $retired->saveQuietly();

    $marks = new NotDuplicateMarks;
    $marks->moveEntry('a', 'd');

    expect(ndmMarksOf('d'))->toBe([])
        ->and($marks->all())->toBe([]);

    // A survivor that is not a person receives nothing, and nothing breaks
    $marks->mark('b', 'd', null);
    $marks->moveEntry('b', '0-ghost');

    expect($marks->all())->toBe([]);
});

it('reads the marks from the entries that hold the key, and loads no other person (UAMS-Web/aether-people#557)', function (): void {
    foreach (range(1, 25) as $number) {
        ndmPerson(sprintf('p%02d', $number));
    }

    (new NotDuplicateMarks)->mark('p03', 'p17', null);

    // Count the entries the query hands back, which is every person the page would load
    $real = mustBe(EntryQueryBuilder::class, Entry::query(), 'the entry query');
    $returned = null;
    $spy = Mockery::mock($real)->makePartial();
    $spy->shouldReceive('get')->andReturnUsing(function () use ($real, &$returned) {
        $returned = $real->get();

        return $returned;
    });
    Entry::partialMock()->shouldReceive('query')->andReturn($spy);

    $pairs = (new NotDuplicateMarks)->all();

    expect($pairs)->toHaveCount(1)
        ->and($pairs[0]['a'])->toBe('p03')
        ->and($pairs[0]['b'])->toBe('p17')
        ->and(mustBe(Collection::class, $returned, 'the entries read')->count())->toBe(1);
});

it('allows a pair only when their suffixes and middle names do not differ, unless they share an identifier', function (): void {
    $named = static fn (string $middle, string $suffix): array => ['person_name' => [
        'first_name' => ['text' => 'Ana'],
        'middle_name' => ['text' => $middle],
        'last_name' => ['text' => 'Rivera'],
        'generational_suffix' => $suffix,
    ]];

    ndmPerson('a', $named('', 'III'));
    ndmPerson('b', $named('', 'IV'));
    ndmPerson('c', $named('', 'III'));
    ndmPerson('d', [...$named('', 'IV'), 'npi' => '1000000001']);
    ndmPerson('e', [...$named('', 'III'), 'npi' => '1000000001']);

    $comparison = PeopleIdentifierComparison::forEntries(array_map(ndmEntry(...), ['a', 'b', 'c', 'd', 'e']));

    expect($comparison->allows('a', 'b'))->toBeFalse()
        ->and($comparison->allows('a', 'c'))->toBeTrue()
        ->and($comparison->allows('d', 'e'))->toBeTrue()
        ->and($comparison->noteFor('d', 'e'))->toBe('Same NPI, but different suffix');
});
