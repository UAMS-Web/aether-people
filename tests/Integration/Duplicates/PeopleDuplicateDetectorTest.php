<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\People\Duplicates\DuplicatePersonCluster;
use UAMSWeb\Aether\People\Duplicates\PeopleDuplicateDetector;
use UAMSWeb\Aether\People\Duplicates\PeopleIdentifierComparison;
use UAMSWeb\Aether\People\Duplicates\PeopleNameComparison;

covers(PeopleDuplicateDetector::class, PeopleIdentifierComparison::class, PeopleNameComparison::class, DuplicatePersonCluster::class);

/**
 * Detection coverage for {@see PeopleDuplicateDetector} (UAMS-Web/uams-statamic-archive#839): multi-signal
 * clustering, confidence ranking, transitive grouping, and the guarantee that
 * detection only suggests, it never mutates entries.
 *
 * @command  vendor/bin/pest tests/Integration/Duplicates/PeopleDuplicateDetectorTest.php
 */

/**
 * Build a person_name structure from a first and last name.
 *
 * @return array<string, mixed>
 */
function dupName(string $first, string $last): array
{
    return [
        'first_name' => ['text' => $first],
        'last_name' => ['text' => $last],
    ];
}

/**
 * Persist a person entry with arbitrary data, bypassing save listeners.
 *
 * @param  array<string, mixed>  $data
 */
function dupMakePerson(string $id, string $slug, array $data): Statamic\Entries\Entry
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->collection(PeopleDuplicateDetector::peopleCollection());
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->id($id);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->slug($slug);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->published(true);
    /** @var Statamic\Entries\Entry $entry */
    $entry = $entry->data($data);
    $entry->saveQuietly();

    /** @var Statamic\Entries\Entry $found */
    $found = Entry::find($id);

    return $found;
}

/**
 * The cluster (if any) that contains the given entry id.
 *
 * @param  list<DuplicatePersonCluster>  $clusters
 */
function dupClusterWith(array $clusters, string $id): ?DuplicatePersonCluster
{
    foreach ($clusters as $cluster) {
        if (\in_array($id, $cluster->entryIds, true)) {
            return $cluster;
        }
    }

    return null;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('duplicates-detector');

    /** @var Collection<array-key, Statamic\Sites\Site> $sites */
    $sites = Site::all();
    $siteHandles = $sites->map(fn (Statamic\Sites\Site $site) => $site->handle())->values()->all();

    /** @var Statamic\Entries\Collection $collection */
    $collection = CollectionFacade::make(PeopleDuplicateDetector::peopleCollection());
    /** @var Statamic\Entries\Collection $collection */
    $collection = $collection->title('People');
    /** @var Statamic\Entries\Collection $collection */
    $collection = $collection->sites($siteHandles);
    /** @var Statamic\Entries\Collection $collection */
    $collection = $collection->routes('/people/{slug}');
    $collection->save();
});

it('flags a shared NPI as a high-confidence cluster', function (): void {
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890']);
    dupMakePerson('b', 'jane-s', ['person_name' => dupName('Janet', 'Smithe'), 'npi' => '1234567890']);
    dupMakePerson('c', 'bob-jones', ['person_name' => dupName('Bob', 'Jones'), 'npi' => '9999999999']);

    $clusters = (new PeopleDuplicateDetector)->detect();

    $cluster = dupClusterWith($clusters, 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->entryIds)->toEqualCanonicalizing(['a', 'b'])
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($cluster->matchedSignals)->toContain('identifier')
        ->and($cluster->notes)->toBe([])
        // Bob (a unique NPI) is not clustered.
        ->and(dupClusterWith($clusters, 'c'))->toBeNull();
});

it('flags a shared email as high confidence', function (): void {
    dupMakePerson('a', 'j-smith', ['person_name' => dupName('Jane', 'Smith'), 'email' => 'JANE@uams.edu']);
    dupMakePerson('b', 'jane-2', ['person_name' => dupName('Jane', 'S'), 'email' => 'jane@uams.edu']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($cluster->matchedSignals)->toContain('email');
});

it('flags a shared name plus phone as high confidence', function (): void {
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith'), 'telephone' => '(501) 555-1212']);
    dupMakePerson('b', 'jane-smith-2', ['person_name' => dupName('Jane', 'Smith'), 'telephone_mobile' => '501-555-1212']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($cluster->matchedSignals)->toContain('name')
        ->and($cluster->matchedSignals)->toContain('phone');
});

it('flags a shared name plus slug stem as medium confidence', function (): void {
    // Same name and same slug stem (the reused/de-duplicated slug), no stronger signal.
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith')]);
    dupMakePerson('b', 'jane-smith-2', ['person_name' => dupName('Jane', 'Smith')]);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_MEDIUM)
        ->and($cluster->matchedSignals)->toContain('name')
        ->and($cluster->matchedSignals)->toContain('slug');
});

it('flags a shared name alone as low confidence', function (): void {
    // Same name, but unrelated slug stems and no other signal.
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith')]);
    dupMakePerson('b', 'js-cardiology', ['person_name' => dupName('Jane', 'Smith')]);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_LOW)
        ->and($cluster->matchedSignals)->toBe(['name']);
});

it('does not cluster clearly distinct people', function (): void {
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1111111111', 'email' => 'jane@x.test']);
    dupMakePerson('b', 'bob-jones', ['person_name' => dupName('Bob', 'Jones'), 'npi' => '2222222222', 'email' => 'bob@x.test']);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('does not cluster entries that merely share missing signals', function (): void {
    // Neither has a name, NPI, email, phone, or comparable slug → no false cluster.
    dupMakePerson('a', 'person-one', ['bio' => 'A']);
    dupMakePerson('b', 'person-two', ['bio' => 'B']);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('clusters transitively across different shared signals', function (): void {
    // a~b by NPI, b~c by email → a, b, c form one cluster.
    dupMakePerson('a', 'jane', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890']);
    dupMakePerson('b', 'jane-2', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890', 'email' => 'jane@uams.edu']);
    dupMakePerson('c', 'jane-3', ['person_name' => dupName('Jane', 'Smith'), 'email' => 'jane@uams.edu']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->entryIds)->toEqualCanonicalizing(['a', 'b', 'c'])
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH);
});

it('matches on a nested Workday identifier', function (): void {
    dupMakePerson('a', 'jane', ['person_name' => dupName('Jane', 'Smith'), 'uams_workday_id' => ['workday_employee_id' => 'E12345']]);
    dupMakePerson('b', 'jane-q', ['person_name' => dupName('Janet', 'Smithe'), 'uams_workday_id' => ['workday_employee_id' => 'E12345']]);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($cluster->matchedSignals)->toContain('identifier');
});

it('ranks clusters strongest-confidence first regardless of input order', function (): void {
    // Insert in REVERSE confidence order (low, then medium, then high) so the output
    // order can only be correct if the ranking sort actually runs, a stable sort that
    // skipped ranking, or a flattened rank scale, would leave them in insertion order.
    // All three clusters are size 2 so the size tie-break never masks the confidence rank.

    // Low: shared name only (unrelated slug stems).
    dupMakePerson('l1', 'zed-zhang', ['person_name' => dupName('Zed', 'Zhang')]);
    dupMakePerson('l2', 'zz-clinic', ['person_name' => dupName('Zed', 'Zhang')]);
    // Medium: shared name + slug stem.
    dupMakePerson('m1', 'amy-adams', ['person_name' => dupName('Amy', 'Adams')]);
    dupMakePerson('m2', 'amy-adams-2', ['person_name' => dupName('Amy', 'Adams')]);
    // High: shared NPI (different names, so identifier is the only signal).
    dupMakePerson('h1', 'bob-brown', ['person_name' => dupName('Bob', 'Brown'), 'npi' => '5555555555']);
    dupMakePerson('h2', 'bobby-browne', ['person_name' => dupName('Bobby', 'Browne'), 'npi' => '5555555555']);

    $clusters = (new PeopleDuplicateDetector)->detect();

    expect($clusters)->toHaveCount(3)
        ->and($clusters[0]->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($clusters[1]->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_MEDIUM)
        ->and($clusters[2]->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_LOW);
});

it('ranks a larger cluster before a smaller one of equal confidence', function (): void {
    // Two high-confidence clusters: one of three entries, one of two. The larger must
    // sort first (the size tie-break after equal confidence).
    dupMakePerson('big1', 'big-a', ['person_name' => dupName('Gail', 'Green'), 'npi' => '6000000001']);
    dupMakePerson('big2', 'big-b', ['person_name' => dupName('Gaile', 'Greene'), 'npi' => '6000000001']);
    dupMakePerson('big3', 'big-c', ['person_name' => dupName('Gayle', 'Grene'), 'npi' => '6000000001']);
    dupMakePerson('sm1', 'sm-a', ['person_name' => dupName('Hank', 'Hill'), 'npi' => '7000000002']);
    dupMakePerson('sm2', 'sm-b', ['person_name' => dupName('Henry', 'Hille'), 'npi' => '7000000002']);

    $clusters = (new PeopleDuplicateDetector)->detect();

    expect($clusters)->toHaveCount(2)
        ->and($clusters[0]->entryIds)->toHaveCount(3)
        ->and($clusters[1]->entryIds)->toHaveCount(2);
});

it('does not cluster the same value held under different identifier kinds', function (): void {
    // The same digits as an NPI on one person and an Epic SER id on another are NOT
    // the same identity, the detector namespaces identifiers by kind. No other signal
    // is shared, so they must not cluster.
    dupMakePerson('a', 'anna-avery', ['person_name' => dupName('Anna', 'Avery'), 'npi' => '123456']);
    dupMakePerson('b', 'boris-bell', ['person_name' => dupName('Boris', 'Bell'), 'epic_ser_id' => '123456']);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('only scans the people collection', function (): void {
    // An entry in another collection that shares an NPI with a person must be ignored -
    // detection is scoped to `people`, so the cross-collection match never clusters.
    /** @var Statamic\Entries\Collection $clinics */
    $clinics = CollectionFacade::make('clinics');
    /** @var Statamic\Entries\Collection $clinics */
    $clinics = $clinics->title('Clinics');
    $clinics->save();

    dupMakePerson('p', 'jane-smith', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890']);

    /** @var Statamic\Entries\Entry $clinicEntry */
    $clinicEntry = Entry::make();
    /** @var Statamic\Entries\Entry $clinicEntry */
    $clinicEntry = $clinicEntry->collection('clinics');
    /** @var Statamic\Entries\Entry $clinicEntry */
    $clinicEntry = $clinicEntry->id('not-a-person');
    /** @var Statamic\Entries\Entry $clinicEntry */
    $clinicEntry = $clinicEntry->slug('a-clinic');
    /** @var Statamic\Entries\Entry $clinicEntry */
    $clinicEntry = $clinicEntry->data(['npi' => '1234567890']);
    $clinicEntry->saveQuietly();

    // Only one person carries that NPI, so there is no people-cluster at all.
    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('keeps scanning for clusters after a non-duplicate singleton', function (): void {
    // 'solo' is unique (its own singleton group, iterated first). The real duplicate pair
    // that follows it must still be detected, the scan must not stop at the singleton.
    dupMakePerson('solo', 'solo', ['person_name' => dupName('Solo', 'Singleton'), 'npi' => '1000000001']);
    dupMakePerson('b', 'dup-one', ['person_name' => dupName('Dup', 'Pair'), 'npi' => '2000000002']);
    dupMakePerson('c', 'dup-two', ['person_name' => dupName('Dup', 'Pair'), 'npi' => '2000000002']);

    $clusters = (new PeopleDuplicateDetector)->detect();

    $cluster = dupClusterWith($clusters, 'b');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->entryIds)->toEqualCanonicalizing(['b', 'c'])
        ->and(dupClusterWith($clusters, 'solo'))->toBeNull();
});

it('matches on a seven-digit phone but not a shorter number', function (): void {
    // Seven digits is the documented minimum. Two people sharing a 7-digit number cluster
    // (medium, phone alone); a six-digit number is too short to match.
    dupMakePerson('a', 'cara-cole', ['person_name' => dupName('Cara', 'Cole'), 'telephone' => '555-1212']);
    dupMakePerson('b', 'drew-dole', ['person_name' => dupName('Drew', 'Dole'), 'telephone' => '555-1212']);
    // A third pair sharing only a 6-digit number must NOT cluster.
    dupMakePerson('c', 'eve-evans', ['person_name' => dupName('Eve', 'Evans'), 'telephone' => '55-1212']);
    dupMakePerson('d', 'finn-frye', ['person_name' => dupName('Finn', 'Frye'), 'telephone' => '55-1212']);

    $clusters = (new PeopleDuplicateDetector)->detect();
    $phoneCluster = dupClusterWith($clusters, 'a');
    /** @var DuplicatePersonCluster $phoneCluster */
    expect($phoneCluster)->not->toBeNull()
        ->and($phoneCluster->entryIds)->toEqualCanonicalizing(['a', 'b'])
        ->and($phoneCluster->matchedSignals)->toContain('phone')
        ->and($phoneCluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_MEDIUM)
        // The six-digit pair is below the threshold and never clusters.
        ->and(dupClusterWith($clusters, 'c'))->toBeNull();
});

it('does not cluster people who share only a first name', function (): void {
    // Same first name, different last name, unrelated slugs, name matching must use the
    // full name, so these are distinct people.
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith')]);
    dupMakePerson('b', 'jane-doe', ['person_name' => dupName('Jane', 'Doe')]);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('does not cluster people who share only a last name', function (): void {
    // Same last name, different first name, unrelated slugs, matching on the last name
    // alone would flag every pair of common surnames as duplicates, so it must not.
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith')]);
    dupMakePerson('b', 'bob-smith', ['person_name' => dupName('Bob', 'Smith')]);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('matches duplicate names written in a non-Latin script', function (): void {
    // Two records for the same person whose name is written in CJK, sharing no other
    // signal and with unrelated slug stems. An ASCII-only normalizer would drop every
    // character and miss the duplicate; the detector must still cluster them by name.
    dupMakePerson('a', 'profile-one', ['person_name' => dupName('李', '伟')]);
    dupMakePerson('b', 'profile-two', ['person_name' => dupName('李', '伟')]);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster)->not->toBeNull()
        ->and($cluster->entryIds)->toEqualCanonicalizing(['a', 'b'])
        ->and($cluster->matchedSignals)->toContain('name')
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_LOW);
});

it('never mutates entries while detecting', function (): void {
    dupMakePerson('a', 'jane-smith', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890', 'bio' => 'Original']);
    dupMakePerson('b', 'jane-smith-2', ['person_name' => dupName('Jane', 'Smith'), 'npi' => '1234567890', 'bio' => 'Second']);

    (new PeopleDuplicateDetector)->detect();

    // Both entries still exist with their original data, detection only suggests.
    /** @var Statamic\Entries\Entry $foundA */
    $foundA = Entry::find('a');
    /** @var string $bioA */
    $bioA = $foundA->get('bio');
    /** @var Statamic\Entries\Entry $foundB */
    $foundB = Entry::find('b');
    /** @var string $bioB */
    $bioB = $foundB->get('bio');

    expect(Entry::find('a'))->not->toBeNull()
        ->and($bioA)->toBe('Original')
        ->and(Entry::find('b'))->not->toBeNull()
        ->and($bioB)->toBe('Second');
});

/**
 * The ids in the one cluster that holds the given entry, sorted, or null when it is in none.
 *
 * @return list<string>|null
 */
function dupClusterIds(string $id): ?array
{
    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), $id);

    if (! $cluster instanceof DuplicatePersonCluster) {
        return null;
    }

    $ids = $cluster->entryIds;
    sort($ids);

    return $ids;
}

it('lists a slot once however many of its values are shared', function (): void {
    // Both the office and the mobile number are shared, yet `phone` is one shared signal.
    dupMakePerson('a', 'js-a', ['person_name' => dupName('Jane', 'Smith'), 'telephone' => '501-555-1111', 'telephone_mobile' => '501-555-2222']);
    dupMakePerson('b', 'js-b', ['person_name' => dupName('Jane', 'Smith'), 'telephone' => '501-555-1111', 'telephone_mobile' => '501-555-2222']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster->matchedSignals)->toBe(['name', 'phone']);
});

it('ranks a medium cluster before a larger low one', function (): void {
    // The low cluster is larger, so only a medium rank above the low rank puts the medium cluster first.
    dupMakePerson('l1', 'low-one', ['person_name' => dupName('Lena', 'Low')]);
    dupMakePerson('l2', 'low-two-x', ['person_name' => dupName('Lena', 'Low')]);
    dupMakePerson('l3', 'low-three-y', ['person_name' => dupName('Lena', 'Low')]);
    dupMakePerson('m1', 'med-one', ['person_name' => dupName('Max', 'Med'), 'telephone' => '501-555-3333']);
    dupMakePerson('m2', 'med-two-z', ['person_name' => dupName('Maxine', 'Med'), 'telephone' => '501-555-3333']);

    $clusters = (new PeopleDuplicateDetector)->detect();

    expect(array_map(static fn (DuplicatePersonCluster $c): string => $c->confidence, $clusters))
        ->toBe([DuplicatePersonCluster::CONFIDENCE_MEDIUM, DuplicatePersonCluster::CONFIDENCE_LOW]);
});

it('keeps entries apart that differ in every signal, even when a third entry links others', function (): void {
    // `a` and `c` share a phone. `b` has a different email than `a`, so it must stay out.
    dupMakePerson('a', 'one', ['email' => 'a@x.test', 'telephone' => '501-555-4444']);
    dupMakePerson('b', 'two', ['email' => 'b@x.test']);
    dupMakePerson('c', 'three', ['telephone' => '501-555-4444']);

    expect(dupClusterIds('a'))->toBe(['a', 'c']);
});

it('does not link two signals of different kinds that hold the same text', function (): void {
    // `a`'s email text is `b`'s slug text. They share nothing else, so `b` must stay out of the phone cluster.
    dupMakePerson('a', 'one', ['email' => 'jane', 'telephone' => '501-555-5555']);
    dupMakePerson('b', 'jane', ['bio' => 'b']);
    dupMakePerson('c', 'three', ['telephone' => '501-555-5555']);

    expect(dupClusterIds('a'))->toBe(['a', 'c']);
});

it('does not link two identifier kinds that hold the same value', function (): void {
    dupMakePerson('a', 'one', ['npi' => 'X1234567', 'telephone' => '501-555-6666']);
    dupMakePerson('b', 'two', ['epic_ser_id' => 'X1234567']);
    dupMakePerson('c', 'three', ['telephone' => '501-555-6666']);

    expect(dupClusterIds('a'))->toBe(['a', 'c']);
});

it('matches each identifier kind on its own', function (string $handle, array $data): void {
    /** @var array<string, mixed> $fields */
    $fields = $data;

    dupMakePerson('a', 'one', $fields);
    dupMakePerson('b', 'two', $fields);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster->matchedSignals)->toBe(['identifier']);
})->with([
    'NPI' => ['npi', ['npi' => '1111111111']],
    'Epic SER id' => ['epic_ser_id', ['epic_ser_id' => 'S-100']],
    'Workday universal id' => ['workday_universal_id', ['uams_workday_id' => ['workday_universal_id' => 'U-100']]],
    'Workday employee id' => ['workday_employee_id', ['uams_workday_id' => ['workday_employee_id' => 'E-100']]],
]);

it('does not match people whose names differ in a part', function (): void {
    // Same last name only; the first and last names run together to the same letters; and the last and first
    // names run together to the same letters.
    dupMakePerson('a', 'one', ['person_name' => dupName('Jane', 'Smith'), 'telephone' => '501-555-7777']);
    dupMakePerson('b', 'two', ['person_name' => dupName('John', 'Smith')]);
    dupMakePerson('c', 'three', ['person_name' => dupName('Janes', 'mith')]);
    dupMakePerson('e', 'five', ['person_name' => dupName('ne', 'Smithja')]);
    dupMakePerson('d', 'four', ['telephone' => '501-555-7777']);

    expect(dupClusterIds('a'))->toBe(['a', 'd']);
});

it('reads a name part that is missing or not text as empty', function (): void {
    // `a` has no usable last name and `d` an empty one, so both are just "jane".
    dupMakePerson('a', 'one', ['person_name' => ['first_name' => ['text' => 'Jane'], 'last_name' => ['text' => 5]]]);
    dupMakePerson('d', 'four', ['person_name' => dupName('Jane', '')]);
    dupMakePerson('e', 'five', ['person_name' => ['first_name' => ['text' => 5], 'last_name' => ['text' => 'Smith']]]);
    dupMakePerson('f', 'six', ['person_name' => dupName('', 'Smith')]);

    expect(dupClusterIds('a'))->toBe(['a', 'd'])
        ->and(dupClusterIds('e'))->toBe(['e', 'f']);
});

it('gives no name to a person whose name holds no letters or digits', function (): void {
    dupMakePerson('a', 'one', ['person_name' => dupName('--', '!!')]);
    dupMakePerson('b', 'two', ['person_name' => dupName('', '')]);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('ignores a value that is not a scalar', function (): void {
    dupMakePerson('a', 'one', ['npi' => ['x'], 'email' => ['x'], 'telephone' => ['5015558888'], 'person_name' => 'Jane Smith']);
    dupMakePerson('b', 'two', ['npi' => ['x'], 'email' => ['x'], 'telephone' => ['5015558888'], 'person_name' => 'Jane Smith']);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('matches an identifier, email and phone that were saved as numbers', function (): void {
    dupMakePerson('a', 'one', ['npi' => 1234567890, 'email' => 12345, 'telephone' => 5015559999]);
    dupMakePerson('b', 'two', ['npi' => '1234567890', 'email' => '12345', 'telephone' => '5015559999']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster->matchedSignals)->toBe(['identifier', 'email', 'phone']);
});

it('ignores spacing and case in identifiers and emails, and any punctuation in a phone', function (): void {
    dupMakePerson('a', 'one', ['npi' => 'AB 12 34', 'email' => '  Jane@UAMS.edu  ', 'telephone' => '(501) 555.9090']);
    dupMakePerson('b', 'two', ['npi' => 'ab1234', 'email' => 'jane@uams.edu', 'telephone' => '501-555-9090']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster->matchedSignals)->toBe(['identifier', 'email', 'phone']);
});

it('gives no identifier or email to a value that is only blank', function (): void {
    dupMakePerson('a', 'one', ['npi' => '   ', 'email' => '   ']);
    dupMakePerson('b', 'two', ['npi' => '   ', 'email' => '   ']);

    expect((new PeopleDuplicateDetector)->detect())->toBe([]);
});

it('groups slugs that differ only by a trailing number', function (): void {
    dupMakePerson('a', 'jane-smith', ['bio' => 'a']);
    dupMakePerson('b', 'jane-smith-2', ['bio' => 'b']);

    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), 'a');
    /** @var DuplicatePersonCluster $cluster */
    expect($cluster->matchedSignals)->toBe(['slug'])
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_LOW);
});

/**
 * The cluster that holds the given entry, asserting there is one.
 */
function dupClusterOf(string $id): DuplicatePersonCluster
{
    $cluster = dupClusterWith((new PeopleDuplicateDetector)->detect(), $id);
    Assert::assertInstanceOf(DuplicatePersonCluster::class, $cluster);

    return $cluster;
}

/**
 * The entry data that holds a value under a field handle, or under `uams_workday_id` for a dotted path.
 *
 * @return array<string, mixed>
 */
function dupIdentifierData(string $path, mixed $value): array
{
    if (! str_contains($path, '.')) {
        return [$path => $value];
    }

    return ['uams_workday_id' => [explode('.', $path)[1] => $value]];
}

/**
 * The data of a person with an NPI and the given shared values.
 *
 * @param  array<string, mixed>  $shared
 * @return array<string, mixed>
 */
function dupWithNpi(string $npi, array $shared): array
{
    return ['npi' => $npi, ...$shared];
}

/**
 * Delete the people with these ids.
 */
function dupRemovePeople(string ...$ids): void
{
    foreach ($ids as $id) {
        $entry = Entry::find($id);
        Assert::assertInstanceOf(Statamic\Entries\Entry::class, $entry);
        $entry->deleteQuietly();
    }
}

/**
 * Two people of one name, each holding the given data, so that only their identifiers decide whether they are listed.
 *
 * @param  array<string, mixed>  $first
 * @param  array<string, mixed>  $second
 * @return list<string>|null The ids of the cluster that holds the first one
 */
function dupSameName(array $first, array $second): ?array
{
    dupMakePerson('p1', 'ana-rivera', ['person_name' => dupName('Ana', 'Rivera'), ...$first]);
    dupMakePerson('p2', 'ana-rivera-2', ['person_name' => dupName('Ana', 'Rivera'), ...$second]);

    return dupClusterIds('p1');
}

it('does not list two people of one name whose values differ in an identifier, and lists them when one is empty', function (string $path, mixed $one, mixed $two): void {
    expect(dupSameName(dupIdentifierData($path, $one), dupIdentifierData($path, $two)))->toBeNull();

    dupRemovePeople('p1', 'p2');

    expect(dupSameName(dupIdentifierData($path, $one), dupIdentifierData($path, '')))->toBe(['p1', 'p2']);
})->with([
    'npi' => ['npi', '1000000001', '1000000002'],
    'universal id' => ['uams_workday_id.workday_universal_id', 'U100', 'U200'],
    'employee id' => ['uams_workday_id.workday_employee_id', '100', '200'],
    'contingent worker id' => ['uams_workday_id.workday_contingent_worker_id', 'C100', 'C200'],
    'student id' => ['uams_workday_id.workday_student_id', 'S100', 'S200'],
]);

it('does not list two people who share an email or a phone number when their identifiers differ', function (string $kind): void {
    $shared = $kind === 'email'
        ? ['email' => 'ana@example.org']
        : ['telephone' => '501-555-0100', 'person_name' => dupName('Ana', 'R')];

    expect(dupSameName(dupWithNpi('1000000001', $shared), dupWithNpi('1000000002', $shared)))->toBeNull();
})->with(['email', 'phone']);

it('lists two people who share a contingent worker or student id with high confidence', function (string $handle): void {
    dupMakePerson('p1', 'one', ['person_name' => dupName('Ana', 'Rivera'), 'uams_workday_id' => [$handle => '7000']]);
    dupMakePerson('p2', 'two', ['person_name' => dupName('Bo', 'Smith'), 'uams_workday_id' => [$handle => '7000']]);

    $cluster = dupClusterOf('p1');

    expect($cluster->entryIds)->toEqualCanonicalizing(['p1', 'p2'])
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_HIGH)
        ->and($cluster->matchedSignals)->toContain('identifier');
})->with(['workday_contingent_worker_id', 'workday_student_id']);

it('lists two people who share one identifier and differ in another, with a note naming both', function (): void {
    dupMakePerson('p1', 'one', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'uams_workday_id' => ['workday_employee_id' => '100']]);
    dupMakePerson('p2', 'two', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'uams_workday_id' => ['workday_employee_id' => '200']]);

    $cluster = dupClusterOf('p1');

    expect($cluster->entryIds)->toEqualCanonicalizing(['p1', 'p2'])
        ->and($cluster->notes)->toBe(['Same NPI, but different Workday employee ID']);
});

it('shows a person who matches two others that differ from each other with both, and drops a group that falls apart', function (): void {
    dupMakePerson('a', 'a', ['person_name' => dupName('Ana', 'Rivera')]);
    dupMakePerson('b', 'b', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001']);
    dupMakePerson('c', 'c', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000002']);
    dupMakePerson('x', 'x', ['person_name' => dupName('Bo', 'Smith'), 'npi' => '1000000003']);
    dupMakePerson('y', 'y', ['person_name' => dupName('Bo', 'Smith'), 'npi' => '1000000004']);

    expect(dupClusterIds('a'))->toBe(['a', 'b', 'c'])
        ->and(dupClusterIds('x'))->toBeNull();
});

it('counts only the pairs the rule allows when it names the matched signals and the confidence', function (): void {
    // b and c differ in NPI, so their shared email is no evidence, while a shares only a name with each
    dupMakePerson('a', 'a', ['person_name' => dupName('Ana', 'Rivera')]);
    dupMakePerson('b', 'b', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'email' => 'ana@example.org']);
    dupMakePerson('c', 'c', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000002', 'email' => 'ana@example.org']);

    $cluster = dupClusterOf('a');

    expect($cluster->entryIds)->toEqualCanonicalizing(['a', 'b', 'c'])
        ->and($cluster->matchedSignals)->toBe(['name'])
        ->and($cluster->confidence)->toBe(DuplicatePersonCluster::CONFIDENCE_LOW);
});

it('never compares one kind of identifier with another', function (): void {
    expect(dupSameName(
        ['uams_workday_id' => ['workday_employee_id' => '100']],
        ['uams_workday_id' => ['workday_contingent_worker_id' => '200']],
    ))->toBe(['p1', 'p2']);
});

it('does not use the Epic SER ID to show two people differ, and lists a shared one with a differing NPI', function (): void {
    expect(dupSameName(['epic_ser_id' => '10'], ['epic_ser_id' => '20']))->toBe(['p1', 'p2']);

    dupRemovePeople('p1', 'p2');

    dupSameName(['epic_ser_id' => '10', 'npi' => '1000000001'], ['epic_ser_id' => '10', 'npi' => '1000000002']);
    $cluster = dupClusterOf('p1');

    expect($cluster->notes)->toBe(['Same Epic SER ID, but different NPI']);
});

it('counts values that differ only in form as the same', function (mixed $one, mixed $two): void {
    expect(dupSameName(['npi' => $one], ['npi' => $two]))->toBe(['p1', 'p2']);
})->with([
    'spaces' => ['1000 0000 01', '1000000001'],
    'case' => ['ab12', 'AB12'],
    'number and text' => [1000000001, '1000000001'],
]);

it('counts values that differ only in leading zeros as the same when comparing, and lists the pair by name', function (): void {
    expect(dupSameName(
        ['uams_workday_id' => ['workday_employee_id' => '000123']],
        ['uams_workday_id' => ['workday_employee_id' => '123']],
    ))->toBe(['p1', 'p2']);
});

it('keeps a value of zeros distinct from nothing when comparing', function (): void {
    expect(dupSameName(
        ['uams_workday_id' => ['workday_employee_id' => '000']],
        ['uams_workday_id' => ['workday_employee_id' => '1']],
    ))->toBeNull();
});

it('reads an identifier that holds a colon whole', function (): void {
    expect(dupSameName(['npi' => 'ab:1'], ['npi' => 'ab:2']))->toBeNull()
        ->and(dupClusterIds('p1'))->toBeNull();
});

it('gives no note to two people who differ in an identifier and share nothing else of the kind', function (): void {
    dupMakePerson('p1', 'one', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'epic_ser_id' => '5']);
    dupMakePerson('p2', 'two', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'epic_ser_id' => '9']);

    $cluster = dupClusterOf('p1');

    expect($cluster->entryIds)->toEqualCanonicalizing(['p1', 'p2'])
        ->and($cluster->notes)->toBe([]);
});

it('does not join two groups through a pair whose identifiers differ', function (): void {
    // b and c share an email but differ in NPI, so the Ana pair and the Bo pair stay two groups
    dupMakePerson('a', 'a', ['person_name' => dupName('Ana', 'Rivera')]);
    dupMakePerson('b', 'b', ['person_name' => dupName('Ana', 'Rivera'), 'npi' => '1000000001', 'email' => 'shared@example.org']);
    dupMakePerson('c', 'c', ['person_name' => dupName('Bo', 'Smith'), 'npi' => '1000000002', 'email' => 'shared@example.org']);
    dupMakePerson('d', 'd', ['person_name' => dupName('Bo', 'Smith')]);

    expect(dupClusterIds('a'))->toBe(['a', 'b'])
        ->and(dupClusterIds('c'))->toBe(['c', 'd']);
});

/**
 * A person_name with a middle name and a generational suffix.
 *
 * @return array<string, mixed>
 */
function dupFullName(string $middle, string $suffix, string $first = 'Ana', string $last = 'Rivera'): array
{
    return [
        ...dupName($first, $last),
        'middle_name' => ['text' => $middle],
        'generational_suffix' => $suffix,
    ];
}

it('does not list two people of one name whose suffixes differ, even when they share a slug stem, phone and email', function (): void {
    $shared = ['telephone' => '5015550100', 'email' => 'ana@example.org'];
    dupMakePerson('p1', 'ana-rivera', [...$shared, 'person_name' => dupFullName('', 'III')]);
    dupMakePerson('p2', 'ana-rivera-2', [...$shared, 'person_name' => dupFullName('', 'IV')]);

    expect(dupClusterWith((new PeopleDuplicateDetector)->detect(), 'p1'))->toBeNull();
});

it('does not list two people of one name whose middle names differ', function (): void {
    dupMakePerson('p1', 'ana-rivera', ['person_name' => dupFullName('Danielle', '')]);
    dupMakePerson('p2', 'ana-rivera-2', ['person_name' => dupFullName('Edward', '')]);

    expect(dupClusterWith((new PeopleDuplicateDetector)->detect(), 'p1'))->toBeNull();
});

it('lists two people of one name when a suffix or middle name is empty, equal or an initial that fits', function (string $leftMiddle, string $leftSuffix, string $rightMiddle, string $rightSuffix): void {
    dupMakePerson('p1', 'ana-rivera', ['person_name' => dupFullName($leftMiddle, $leftSuffix)]);
    dupMakePerson('p2', 'ana-rivera-2', ['person_name' => dupFullName($rightMiddle, $rightSuffix)]);

    expect(dupClusterOf('p1')->entryIds)->toEqualCanonicalizing(['p1', 'p2']);
})->with([
    'no suffix or middle name' => ['', '', '', ''],
    'a suffix on one side' => ['', 'Jr', '', ''],
    'a middle name on one side' => ['Danielle', '', '', ''],
    'Jr and Jr.' => ['', 'Jr', '', 'Jr.'],
    'D and Danielle' => ['D', '', 'Danielle', ''],
    'D. and Danielle' => ['D.', '', 'Danielle', ''],
    'D and D.' => ['D', '', 'D.', ''],
]);

it('does not list two people whose middle initials do not fit', function (string $left, string $right): void {
    dupMakePerson('p1', 'ana-rivera', ['person_name' => dupFullName($left, '')]);
    dupMakePerson('p2', 'ana-rivera-2', ['person_name' => dupFullName($right, '')]);

    expect(dupClusterWith((new PeopleDuplicateDetector)->detect(), 'p1'))->toBeNull();
})->with([
    'D and E' => ['D', 'E'],
    'D and Edward' => ['D', 'Edward'],
]);

it('lists two people who share an identifier and differ in suffix or middle name, with a note naming the difference', function (): void {
    dupMakePerson('p1', 'one', ['person_name' => dupFullName('Danielle', 'III'), 'npi' => '1000000001']);
    dupMakePerson('p2', 'two', ['person_name' => dupFullName('Edward', 'IV'), 'npi' => '1000000001']);

    $cluster = dupClusterOf('p1');

    expect($cluster->entryIds)->toEqualCanonicalizing(['p1', 'p2'])
        ->and($cluster->notes)->toBe(['Same NPI, but different suffix and middle name']);
});

it('keeps a person who matches two others that differ from each other listed with both', function (): void {
    dupMakePerson('p1', 'ana-rivera', ['person_name' => dupFullName('', '')]);
    dupMakePerson('p2', 'ana-rivera-2', ['person_name' => dupFullName('', 'III')]);
    dupMakePerson('p3', 'ana-rivera-3', ['person_name' => dupFullName('', 'IV')]);

    expect(dupClusterOf('p1')->entryIds)->toEqualCanonicalizing(['p1', 'p2', 'p3']);
});

it('compares the suffix and the middle name only for people with the same first and last name', function (): void {
    dupMakePerson('p1', 'one', ['person_name' => dupFullName('Danielle', 'III'), 'npi' => '1000000001']);
    dupMakePerson('p2', 'two', ['person_name' => dupFullName('Edward', 'IV', first: 'Bea'), 'email' => 'x@example.org', 'telephone' => '5015550100']);
    dupMakePerson('p3', 'three', ['person_name' => dupFullName('Edward', 'IV', first: 'Bea'), 'email' => 'x@example.org', 'telephone' => '5015550100']);

    expect(dupClusterOf('p2')->entryIds)->toEqualCanonicalizing(['p2', 'p3']);
});
