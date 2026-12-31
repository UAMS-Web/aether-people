<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Duplicates;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The pairs of people an editor has said are different people (UAMS-Web/aether-people#548).
 *
 * A mark lives in the data of the entry with the lower id of the pair, under `not_duplicates`, so it moves with
 * the content between servers and survives a cleared cache. The key is not a blueprint field: a save from the
 * Control Panel merges the submitted fields into the entry and leaves other data alone. Each mark names the other
 * entry, the user and the time, and the identifiers the two shared when it was made, so a pair that later shares
 * another one is listed again.
 */
final class NotDuplicateMarks
{
    /** The key in the entry data that holds the marks. */
    public const string KEY = 'not_duplicates';

    /**
     * The id of an entry, as a string.
     */
    public static function idOf(Entry $entry): string
    {
        $id = $entry->id();

        // An entry that exists has a string id, so the fallback only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($id) ? $id : '';
    }

    /**
     * The id of a signed-in user, as a string, or null when there is none.
     */
    public static function userIdOf(mixed $user): ?string
    {
        if (! $user instanceof Authenticatable) {
            return null;
        }

        $id = $user->getAuthIdentifier();

        return \is_string($id) || \is_int($id) ? (string) $id : null;
    }

    /**
     * The marks held in an entry's data, with anything that is not a mark left out.
     *
     * @param  mixed  $raw  The value under the key.
     * @return list<array{with: string, by: string|null, at: string, shared: array<string, string>}>
     */
    public static function fromData(mixed $raw): array
    {
        if (! \is_array($raw)) {
            return [];
        }

        $marks = [];

        foreach ($raw as $row) {
            if (! \is_array($row) || ! \is_string($row['with'] ?? null) || $row['with'] === '') {
                continue;
            }

            $shared = [];

            foreach (\is_array($row['shared'] ?? null) ? $row['shared'] : [] as $kind => $value) {
                if (\is_string($kind) && \is_string($value)) {
                    $shared[$kind] = $value;
                }
            }

            $marks[] = [
                'with' => $row['with'],
                'by' => \is_string($row['by'] ?? null) ? $row['by'] : null,
                'at' => \is_string($row['at'] ?? null) ? $row['at'] : '',
                'shared' => $shared,
            ];
        }

        return $marks;
    }

    /**
     * Say that two people are different people.
     *
     * @param  string  $a  An entry id
     * @param  string  $b  Another entry id
     * @param  string|null  $userId  The user who says so
     * @return bool False when the pair was marked already with the same identifiers, or an entry is missing or the same
     */
    public function mark(string $a, string $b, ?string $userId): bool
    {
        $plan = $this->plan($a, $b);

        if ($plan === null) {
            return false;
        }

        $plan['marks'][] = ['with' => $plan['high'], 'by' => $userId, 'at' => now()->toIso8601String(), 'shared' => $plan['shared']];

        $this->write($plan['entry'], $plan['marks']);

        return true;
    }

    /**
     * Whether {@see self::mark()} would write a mark for the pair, without writing it.
     */
    public function wouldMark(string $a, string $b): bool
    {
        return $this->plan($a, $b) !== null;
    }

    /**
     * Whether an id is a person.
     */
    public function knows(string $id): bool
    {
        return $this->person($id) instanceof Entry;
    }

    /**
     * What marking a pair would write: the entry that holds the mark, the other id, the identifiers the two share now,
     * and the marks that entry keeps. Null when there is nothing to write: an entry is missing or the same, or the pair
     * is marked already with the same identifiers.
     *
     * A pair marked already is marked again only when it has come to share another identifier since, which is the one
     * case the detector lists a marked pair; the new mark replaces the old.
     *
     * @return array{entry: Entry, high: string, shared: array<string, string>, marks: list<array{with: string, by: string|null, at: string, shared: array<string, string>}>}|null
     */
    private function plan(string $a, string $b): ?array
    {
        [$low, $high] = self::ordered($a, $b);

        $lowEntry = $this->person($low);
        $highEntry = $this->person($high);

        if ($low === $high || ! $lowEntry instanceof Entry || ! $highEntry instanceof Entry) {
            return null;
        }

        $shared = PeopleIdentifierComparison::sharedBetween(
            PeopleDuplicateDetector::identitiesOf($lowEntry),
            PeopleDuplicateDetector::identitiesOf($highEntry),
        );

        $marks = [];

        foreach (self::fromData($lowEntry->get(self::KEY)) as $held) {
            if ($held['with'] !== $high) {
                $marks[] = $held;
            } elseif ($held['shared'] === $shared) {
                return null;
            }
        }

        return ['entry' => $lowEntry, 'high' => $high, 'shared' => $shared, 'marks' => $marks];
    }

    /**
     * Put a pair back, so the detector may list it again.
     *
     * @return bool False when the pair was not marked
     */
    public function unmark(string $a, string $b): bool
    {
        [$low, $high] = self::ordered($a, $b);

        $entry = $this->person($low);

        if (! $entry instanceof Entry) {
            return false;
        }

        $marks = self::fromData($entry->get(self::KEY));
        $kept = array_values(array_filter($marks, static fn (array $mark): bool => $mark['with'] !== $high));

        if (\count($kept) === \count($marks)) {
            return false;
        }

        $this->write($entry, $kept);

        return true;
    }

    /**
     * Every marked pair, with who marked it and when, oldest first.
     *
     * @return list<array{a: string, b: string, by: string|null, at: string}>
     */
    public function all(): array
    {
        $pairs = [];

        foreach ($this->people() as $entry) {
            $id = self::idOf($entry);

            foreach (self::fromData($entry->get(self::KEY)) as $mark) {
                $pairs[] = ['a' => $id, 'b' => $mark['with'], 'by' => $mark['by'], 'at' => $mark['at']];
            }
        }

        usort($pairs, static fn (array $x, array $y): int => strcmp($x['at'], $y['at']));

        return $pairs;
    }

    /**
     * Drop every mark that names a deleted entry, and the marks the entry held itself.
     */
    public function forgetEntry(string $id): void
    {
        foreach ($this->people() as $entry) {
            $marks = self::fromData($entry->get(self::KEY));
            $kept = $entry->id() === $id
                ? []
                : array_values(array_filter($marks, static fn (array $mark): bool => $mark['with'] !== $id));

            if (\count($kept) !== \count($marks)) {
                $this->write($entry, $kept);
            }
        }
    }

    /**
     * Give the marks of an entry that a merge retires to the entry that stays.
     *
     * A pair that would name one entry twice is dropped, and so is one the survivor already holds.
     *
     * @param  string  $fromId  The retired entry
     * @param  string  $toId  The survivor
     */
    public function moveEntry(string $fromId, string $toId): void
    {
        $moves = [];

        foreach ($this->people() as $entry) {
            foreach (self::fromData($entry->get(self::KEY)) as $mark) {
                $holder = self::idOf($entry);

                if ($holder === $fromId || $mark['with'] === $fromId) {
                    $moves[] = [$holder === $fromId ? $mark['with'] : $holder, $mark];
                }
            }
        }

        $this->forgetEntry($fromId);

        foreach ($moves as [$other, $mark]) {
            if ($other === $toId || ! $this->person($other) instanceof Entry) {
                continue;
            }

            $this->put($toId, $other, $mark);
        }
    }

    /**
     * Order two ids so a pair has one holder, the lower.
     *
     * @return array{string, string}
     */
    public static function ordered(string $a, string $b): array
    {
        // Equal ids give the same pair either way round, and strcmp returns exactly -1, 0 or 1.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: SmallerOrEqualToSmaller, DecrementInteger
        return strcmp($a, $b) <= 0 ? [$a, $b] : [$b, $a];
    }

    /**
     * Store a mark that already exists on the holder of the pair, unless it holds one.
     *
     * @param  array{with: string, by: string|null, at: string, shared: array<string, string>}  $mark
     */
    private function put(string $a, string $b, array $mark): void
    {
        [$low, $high] = self::ordered($a, $b);

        $entry = $this->person($low);

        if (! $entry instanceof Entry) {
            return;
        }

        $marks = self::fromData($entry->get(self::KEY));

        foreach ($marks as $held) {
            if ($held['with'] === $high) {
                return;
            }
        }

        $marks[] = [...$mark, 'with' => $high];

        $this->write($entry, $marks);
    }

    /**
     * Save an entry's marks, or take the key off when none is left.
     *
     * @param  list<array{with: string, by: string|null, at: string, shared: array<string, string>}>  $marks
     */
    private function write(Entry $entry, array $marks): void
    {
        if ($marks === []) {
            $entry->remove(self::KEY);
        } else {
            $entry->set(self::KEY, $marks);
        }

        $entry->saveQuietly();
    }

    private function person(string $id): ?Entry
    {
        $entry = EntryFacade::find($id);

        return $entry instanceof Entry && $entry->collectionHandle() === PeopleCollection::handle() ? $entry : null;
    }

    /**
     * The people entries that hold at least one mark.
     *
     * Asks the query for the entries that have the key, so the Stache answers from its index of that key and the rest of
     * the people are never loaded (UAMS-Web/aether-people#557). The index is built from every entry once, then kept up to
     * date by each save and read from the Stache cache by the next request, so a page that lists marks costs about what
     * another Control Panel page does however many people there are.
     *
     * @return list<Entry>
     */
    private function people(): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());
        $query->whereNotNull(self::KEY);

        $held = [];

        /** @var Collection<int, Entry> $entries */
        $entries = $query->get();

        foreach ($entries as $entry) {
            if (self::fromData($entry->get(self::KEY)) !== []) {
                $held[] = $entry;
            }
        }

        return $held;
    }
}
