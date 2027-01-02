<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Duplicates;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Flags clusters of `people` entries that likely describe the same real person (UAMS-Web/uams-statamic-archive#839).
 *
 * Centralizing every WordPress profile into one `people` collection guarantees
 * duplicate clusters (the same human imported from People Showcase and Find-a-Doc).
 * This detector groups entries that share at least one matching signal and tags
 * each cluster with a confidence level so a reviewer can triage strong matches
 * before handing a cluster to the UAMS-Web/uams-statamic-archive#838 merge tool. It NEVER mutates entries, it
 * only suggests.
 *
 * No single field is reliably present on every entry, so the detector unions on
 * any shared signal and derives confidence from the strongest signal actually
 * shared within the resulting cluster:
 *
 *   - identifier (NPI / Epic SER / Workday IDs) or email → high
 *   - name + phone → high
 *   - name + slug stem, or phone alone → medium
 *   - name alone, or slug stem alone → low
 *
 * Two entries that both hold a value for the NPI or a Workday ID and differ in it are never joined (see
 * {@see PeopleIdentifierComparison}), and the signals and the confidence of a cluster count only pairs that are allowed.
 *
 * The matching strategy is intentionally tunable (see UAMS-Web/uams-statamic-archive#839); confidence keeps
 * false positives from drowning real matches rather than dropping them.
 */
class PeopleDuplicateDetector
{
    /**
     * The collection scanned for duplicates. Detecting across collections is out of scope.
     */
    public static function peopleCollection(): string
    {
        return PeopleCollection::handle();
    }

    /**
     * Exact-identifier handles read from the entry (kind => dot-path into entry data).
     *
     * Any shared identifier is near-certain evidence of the same person, unless the two entries also hold a different
     * value for the NPI or a Workday ID, which {@see PeopleIdentifierComparison} decides.
     *
     * @var array<string, string>
     */
    // PCOV attributes no coverage to a constant's initializer, so its mutants report uncovered. The identifier-kind
    // dataset in the detector test pins every entry, and the kind-collision test pins the handles apart.
    // @pest-mutate-ignore: RemoveArrayItem
    private const array IDENTIFIER_PATHS = [
        'npi' => 'npi',
        'epic_ser_id' => 'epic_ser_id',
        'workday_universal_id' => 'uams_workday_id.workday_universal_id',
        'workday_employee_id' => 'uams_workday_id.workday_employee_id',
        'workday_contingent_worker_id' => 'uams_workday_id.workday_contingent_worker_id',
        'workday_student_id' => 'uams_workday_id.workday_student_id',
    ];

    /**
     * The identifiers of one person as they are compared: kind => value.
     *
     * @return array<string, string>
     */
    public static function identitiesOf(Entry $entry): array
    {
        return PeopleIdentifierComparison::identityOf((new self)->signalsFor($entry)['identifier']);
    }

    /**
     * Detect candidate duplicate clusters across the `people` collection.
     *
     * @return list<DuplicatePersonCluster> Clusters of ≥2 entries, strongest confidence first.
     */
    public function detect(): array
    {
        // Signals per entry id: ['identifier' => [...], 'email' => [...], 'name' => [...], 'phone' => [...], 'slug' => [...]]
        /** @var array<string, array<string, list<string>>> $entrySignals */
        $entrySignals = [];

        // Buckets keyed by "slot|value" → entry ids sharing that exact signal value
        /** @var array<string, list<string>> $buckets */
        $buckets = [];

        // The identifiers of each entry as they are compared: id => kind => value
        /** @var array<string, array<string, string>> $identities */
        $identities = [];

        // The pairs an editor marked as different people: lower id => higher id => what they shared then
        /** @var array<string, array<string, array<string, string>>> $marks */
        $marks = [];

        // The parts of each name that decide whether two people with the same first and last name differ: id => parts
        /** @var array<string, array{first: string, last: string, middle: string, suffix: string}|null> $names */
        $names = [];

        // Build the per-entry signals and the shared-value buckets in one pass
        foreach ($this->peopleEntries() as $entry) {
            $id = $entry->id();
            // Skip entries without a usable string id
            // An entry's id is a string, so no test reaches this guard, which only narrows the type.
            // @pest-mutate-ignore: ContinueToBreak
            if (! \is_string($id)) {
                continue;
            }

            // The Stache never holds an entry with an empty id, so this guard is defensive and no test can reach it.
            // @pest-mutate-ignore: EmptyStringToNotEmpty, ContinueToBreak
            if ($id === '') {
                continue;
            }

            $signals = $this->signalsFor($entry);
            $entrySignals[$id] = $signals;
            $identities[$id] = PeopleIdentifierComparison::identityOf($signals['identifier']);
            $names[$id] = PeopleNameComparison::partsOf($entry->get('person_name'));

            foreach (NotDuplicateMarks::fromData($entry->get(NotDuplicateMarks::KEY)) as $mark) {
                [$low, $high] = NotDuplicateMarks::ordered($id, $mark['with']);
                $marks[$low][$high] = $mark['shared'];
            }

            // Index each non-empty signal value so entries sharing it can be merged
            foreach ($signals as $slot => $values) {
                foreach ($values as $value) {
                    // The slot names are fixed words and none is the start of another, so the separator and its place
                    // beside the slot never change which entries share a bucket.
                    // @pest-mutate-ignore: ConcatRemoveRight, ConcatSwitchSides
                    $slotPrefix = $slot.'|';
                    // Every key puts the value on the same side of the prefix, so the order never changes which entries
                    // share a bucket.
                    // @pest-mutate-ignore: ConcatSwitchSides
                    $buckets[$slotPrefix.$value][] = $id;
                }
            }
        }

        // Union every pair of entries that share at least one signal value, unless their identifiers show they differ
        $unionFind = new PeopleDuplicateUnionFind(array_keys($entrySignals));
        $comparison = new PeopleIdentifierComparison($identities, $marks, $names);

        foreach ($buckets as $ids) {
            // Each pair is decided on its own, so a person who matches two others that differ from each other joins both
            foreach ($ids as $position => $id) {
                // The comparison reads a pair the same in either order, and an entry never differs from itself, so a slice
                // that also holds earlier ids or the entry itself unions the same groups.
                // owner: @joshdaugherty, review: 2027-01-30
                // @pest-mutate-ignore: PlusToMinus, UnwrapArraySlice, DecrementInteger
                foreach (\array_slice($ids, $position + 1) as $other) {
                    if ($comparison->allows($id, $other)) {
                        $unionFind->union($id, $other);
                    }
                }
            }
        }

        return $this->buildClusters($unionFind->groups(), $entrySignals, $comparison);
    }

    /**
     * Build confidence-ranked clusters from the union-find groups.
     *
     * @param  array<string, list<string>>  $groups  Root id => member ids.
     * @param  array<string, array<string, list<string>>>  $entrySignals  Per-entry signal values.
     * @param  PeopleIdentifierComparison  $comparison  Which pairs the identifiers allow.
     * @return list<DuplicatePersonCluster>
     */
    private function buildClusters(array $groups, array $entrySignals, PeopleIdentifierComparison $comparison): array
    {
        $clusters = [];

        foreach ($groups as $members) {
            // A cluster needs at least two entries to be a duplicate candidate
            // A group of one has no shared signal and is skipped by the check below, so this one is only a saving.
            // @pest-mutate-ignore: DecrementInteger
            if (\count($members) < 2) {
                continue;
            }

            // Determine which signal types are actually shared by ≥2 members
            $sharedSignals = $this->sharedSignals($members, $entrySignals, $comparison);

            // A transitive group can end up with no signal shared by ≥2 members
            // (linked only through a now-pruned value); skip those non-clusters.
            // A group only forms when a bucket holds two entries, which makes some signal shared, so no test reaches this guard.
            // @pest-mutate-ignore: ContinueToBreak
            if ($sharedSignals === []) {
                continue;
            }

            $clusters[] = new DuplicatePersonCluster(
                $members,
                $this->confidenceFor($sharedSignals),
                $sharedSignals,
                $this->notesFor($members, $comparison),
            );
        }

        // Strongest confidence first, then larger clusters, for review ergonomics
        usort($clusters, function (DuplicatePersonCluster $a, DuplicatePersonCluster $b): int {
            $rank = $this->confidenceRank($b->confidence) <=> $this->confidenceRank($a->confidence);

            return $rank !== 0 ? $rank : \count($b->entryIds) <=> \count($a->entryIds);
        });

        return $clusters;
    }

    /**
     * Signal types shared by at least two members of the cluster whose identifiers allow them to be listed together.
     *
     * @param  list<string>  $members  Cluster entry ids.
     * @param  array<string, array<string, list<string>>>  $entrySignals  Per-entry signal values.
     * @param  PeopleIdentifierComparison  $comparison  Which pairs the identifiers allow.
     * @return list<string> Shared slot names (`identifier`, `email`, `name`, `phone`, `slug`).
     */
    private function sharedSignals(array $members, array $entrySignals, PeopleIdentifierComparison $comparison): array
    {
        $shared = [];

        foreach (['identifier', 'email', 'name', 'phone', 'slug'] as $slot) {
            // The members that carry each distinct value for this slot
            $holders = [];

            foreach ($members as $id) {
                foreach ($entrySignals[$id][$slot] ?? [] as $value) {
                    $holders[$value][$id] = $id;
                }
            }

            // The slot is shared when two members that hold the same value are allowed together
            foreach ($holders as $ids) {
                if ($comparison->hasAllowedPair(array_values($ids))) {
                    $shared[] = $slot;

                    break;
                }
            }
        }

        return $shared;
    }

    /**
     * The notes on the pairs of a cluster that share one identifier and differ in another, once each.
     *
     * @param  list<string>  $members  Cluster entry ids.
     * @return list<string>
     */
    private function notesFor(array $members, PeopleIdentifierComparison $comparison): array
    {
        $notes = [];

        foreach ($members as $position => $id) {
            // The note is the same for a pair in either order and absent for an entry against itself, and the notes are
            // keyed by their text, so a wider slice collects the same notes.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: PlusToMinus, UnwrapArraySlice, DecrementInteger
            foreach (\array_slice($members, $position + 1) as $other) {
                $note = $comparison->noteFor($id, $other);

                if ($note !== null) {
                    $notes[$note] = $note;
                }
            }
        }

        return array_values($notes);
    }

    /**
     * Map the shared signals to a confidence level.
     *
     * @param  list<string>  $shared  Shared slot names.
     */
    private function confidenceFor(array $shared): string
    {
        // Slot names are plain strings, where strict and loose comparison agree.
        // @pest-mutate-ignore: TrueToFalse
        $hasIdentifier = \in_array('identifier', $shared, true);
        // Slot names are plain strings, where strict and loose comparison agree.
        // @pest-mutate-ignore: TrueToFalse
        $hasEmail = \in_array('email', $shared, true);
        // Slot names are plain strings, where strict and loose comparison agree.
        // @pest-mutate-ignore: TrueToFalse
        $hasName = \in_array('name', $shared, true);
        // Slot names are plain strings, where strict and loose comparison agree.
        // @pest-mutate-ignore: TrueToFalse
        $hasPhone = \in_array('phone', $shared, true);
        // Slot names are plain strings, where strict and loose comparison agree.
        // @pest-mutate-ignore: TrueToFalse
        $hasSlug = \in_array('slug', $shared, true);

        // An exact identifier or email, or a name corroborated by a phone number,
        // is near-certain.
        if ($hasIdentifier || $hasEmail || ($hasName && $hasPhone)) {
            return DuplicatePersonCluster::CONFIDENCE_HIGH;
        }

        // A name backed by a matching slug stem, or a shared phone number, is worth review.
        if (($hasName && $hasSlug) || $hasPhone) {
            return DuplicatePersonCluster::CONFIDENCE_MEDIUM;
        }

        // A name (or slug stem) alone is weak, many people share a name.
        return DuplicatePersonCluster::CONFIDENCE_LOW;
    }

    /**
     * Numeric rank for sorting confidence levels (higher is stronger).
     */
    private function confidenceRank(string $confidence): int
    {
        return match ($confidence) {
            // Any rank that keeps high above medium orders the same, so raising it is not observable.
            // @pest-mutate-ignore: IncrementInteger
            DuplicatePersonCluster::CONFIDENCE_HIGH => 3,
            DuplicatePersonCluster::CONFIDENCE_MEDIUM => 2,
            // Any rank that keeps low below medium orders the same, so lowering it is not observable.
            // @pest-mutate-ignore: DecrementInteger
            default => 1,
        };
    }

    /**
     * Extract the normalized matching signals for one entry.
     *
     * @return array<string, list<string>> Slot name => list of normalized values (empties dropped).
     */
    private function signalsFor(Entry $entry): array
    {
        // data() is loosely typed on the concrete entry; narrow to a values collection
        /** @var Collection<string, mixed> $dataCollection */
        $dataCollection = $entry->data();

        /** @var array<string, mixed> $data */
        $data = $dataCollection->all();

        // Exact identifiers, namespaced by kind so an NPI never collides with an Epic id
        $identifiers = [];
        foreach (self::IDENTIFIER_PATHS as $kind => $path) {
            $normalized = $this->normalizeIdentifier(Arr::get($data, $path));
            if ($normalized !== null) {
                // The kinds are fixed words and none is the start of another, so the separator and its place beside
                // the kind never change which entries share an identifier.
                // @pest-mutate-ignore: ConcatRemoveRight, ConcatSwitchSides
                $kindPrefix = $kind.':';
                // Every identifier puts the value on the same side of the prefix, so the order never changes which
                // entries share an identifier.
                // @pest-mutate-ignore: ConcatSwitchSides
                $identifiers[] = $kindPrefix.$normalized;
            }
        }

        // Office and mobile numbers, normalized to digits
        $phones = [];
        foreach (['telephone', 'telephone_mobile'] as $phoneHandle) {
            $phone = $this->normalizePhone(Arr::get($data, $phoneHandle));
            if ($phone !== null) {
                $phones[] = $phone;
            }
        }

        return [
            'identifier' => $identifiers,
            'email' => $this->valueList($this->normalizeEmail(Arr::get($data, 'email'))),
            'name' => $this->valueList($this->normalizeName(Arr::get($data, 'person_name'))),
            // The two numbers can be the same, which lists one bucket entry twice for the same id and unions it with itself,
            // and the keys of the list are never read, so neither call is observable.
            // @pest-mutate-ignore: UnwrapArrayUnique, UnwrapArrayValues
            'phone' => array_values(array_unique($phones)),
            'slug' => $this->valueList($this->normalizeSlug($entry->slug())),
        ];
    }

    /**
     * Wrap a single nullable value as a list, dropping null.
     *
     * @return list<string>
     */
    private function valueList(?string $value): array
    {
        return $value === null ? [] : [$value];
    }

    /**
     * Normalize a person_name structure to a "first last" key.
     *
     * @param  mixed  $personName  The raw `person_name` field value.
     * @return string|null Lowercased alphanumeric name, or null when both parts are empty.
     */
    private function normalizeName(mixed $personName): ?string
    {
        // Without this return a non-array reads as no name parts and gives the same null.
        // @pest-mutate-ignore: RemoveEarlyReturn
        if (! \is_array($personName)) {
            return null;
        }

        $first = Arr::get($personName, 'first_name.text');
        $last = Arr::get($personName, 'last_name.text');

        $first = \is_string($first) ? $first : '';
        $last = \is_string($last) ? $last : '';

        // Collapse to lowercase words, dropping punctuation, so "O'Neil" == "oneil".
        // The class is Unicode-aware (\p{L}\p{N} with the /u flag) so non-Latin names
        // (CJK, Cyrillic, accented Latin) keep their letters and produce a stable key
        // instead of normalizing to null, duplicate detection must work for every name.
        $fullName = $first.' '.$last;
        // preg_replace() returns null only for a bad pattern or invalid UTF-8 the lowercase call cannot leave, and the trim
        // below does the same work as this one, so neither is observable on its own.
        // @pest-mutate-ignore: EmptyStringToNotEmpty, UnwrapTrim
        $key = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($fullName)) ?? '');
        // preg_replace() returns a string here, so the cast is a type narrowing, and this trim is the second of two that
        // do the same work.
        // @pest-mutate-ignore: RemoveStringCast, UnwrapTrim
        $key = trim((string) preg_replace('/\s+/', ' ', $key));

        return $key === '' ? null : $key;
    }

    /**
     * Normalize an exact identifier (trim, lowercase, strip internal whitespace).
     *
     * @param  mixed  $value  The raw identifier value.
     */
    private function normalizeIdentifier(mixed $value): ?string
    {
        if (! \is_scalar($value)) {
            return null;
        }

        // The whitespace strip removes what the trim would, so the trim is not observable.
        // @pest-mutate-ignore: UnwrapTrim
        $normalized = preg_replace('/\s+/', '', mb_strtolower(trim((string) $value)));

        return ($normalized === null || $normalized === '') ? null : $normalized;
    }

    /**
     * Normalize an email (trim + lowercase).
     *
     * @param  mixed  $value  The raw email value.
     */
    private function normalizeEmail(mixed $value): ?string
    {
        if (! \is_scalar($value)) {
            return null;
        }

        $normalized = mb_strtolower(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Normalize a phone number to digits only, requiring enough digits to matter.
     *
     * @param  mixed  $value  The raw phone value.
     */
    private function normalizePhone(mixed $value): ?string
    {
        if (! \is_scalar($value)) {
            return null;
        }

        $stripped = preg_replace('/\D+/', '', (string) $value);
        // preg_replace() returns null only for a bad pattern or invalid UTF-8, neither of which this input can be.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $digits = $stripped ?? '';

        // Require at least 7 digits so partial extensions never match coincidentally
        return \strlen($digits) >= 7 ? $digits : null;
    }

    /**
     * Normalize a slug to its stem, stripping the trailing `-N` de-duplication suffix.
     *
     * @param  mixed  $slug  The entry slug.
     */
    private function normalizeSlug(mixed $slug): ?string
    {
        // An entry's slug is a string or null, so no test reaches this return, which only narrows the type.
        // @pest-mutate-ignore: RemoveEarlyReturn
        if (! \is_scalar($slug)) {
            return null;
        }

        // "jane-smith-2" → "jane-smith" so a freed-then-reused slug still matches
        // An entry's slug is already a trimmed string, so the cast and the trim have nothing to change.
        // @pest-mutate-ignore: RemoveStringCast, UnwrapTrim
        $stripped = preg_replace('/-\d+$/', '', mb_strtolower(trim((string) $slug)));
        // preg_replace() returns null only for a bad pattern or invalid UTF-8, which a slug cannot be.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $stem = $stripped ?? '';

        // A slug is a non-empty string or null here (the repository drops a leading hyphen and an empty slug is null), so no stem is empty.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return $stem === '' ? null : $stem;
    }

    /**
     * Load the people entries to scan.
     *
     * @return iterable<Entry>
     */
    private function peopleEntries(): iterable
    {
        // Cast the facade's contract builder to the concrete Stache builder
        // (its declared return type omits where()/get()).
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();

        // Filter in place (the builder is fluent) so $query keeps its concrete type
        $query->where('collection', self::peopleCollection());

        /** @var Collection<int, Entry> $entries */
        $entries = $query->get();

        return $entries;
    }
}
