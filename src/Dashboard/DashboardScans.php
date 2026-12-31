<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Dashboard;

use Illuminate\Support\Facades\Cache;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Duplicates\PeopleDuplicateDetector;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;
use UAMSWeb\Aether\People\Support\WorkdayGender;

/**
 * The saved results of the scans behind the two people dashboard widgets (UAMS-Web/aether-people#543).
 *
 * Both lists need every `people` entry: the duplicate search compares them all, and the gender
 * override list asks Statamic to index a field for all of them. On a site with thousands of people
 * that passes a request's time limit, so the scheduled `people:scan-dashboard-lists` command makes
 * each result and keeps it here, with the time it was made, and a widget only reads it.
 *
 * A saved result holds ids and the few values needed to order and describe them. A widget reads each
 * entry again by id when it renders, so a person who has been merged, deleted or cleared since the
 * scan drops out of the list without a new scan.
 */
final class DashboardScans
{
    /**
     * The cache key prefix of a saved result.
     */
    private const string KEY_PREFIX = 'aether-people.dashboard-scan.';

    /**
     * The name of the duplicate people result.
     */
    public const string DUPLICATES = 'duplicates';

    /**
     * The name of the gender overrides to review result.
     */
    public const string GENDER_OVERRIDES = 'gender-overrides';

    /**
     * Search every person for likely duplicates and save the clusters.
     *
     * @return int The number of clusters saved
     */
    public function scanDuplicates(): int
    {
        $clusters = [];

        foreach ((new PeopleDuplicateDetector)->detect() as $cluster) {
            $clusters[] = [
                'confidence' => $cluster->confidence,
                'signals' => $cluster->matchedSignals,
                'ids' => $cluster->entryIds,
            ];
        }

        $this->save(self::DUPLICATES, $clusters);

        return \count($clusters);
    }

    /**
     * Find the people whose gender override Workday has disagreed with and save their ids.
     *
     * @return int The number of people saved
     */
    public function scanGenderOverrides(): int
    {
        $gender = app(WorkdayGender::class);

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();

        $query->where('collection', PeopleEditingScope::COLLECTION);

        // The flag is only a first cut, since isFlagged() below re-reads it with the override. The result is assigned,
        // because a mutation run cannot be told to leave a bare statement-level call alone.
        /** @var EntryQueryBuilder $query */
        $query = $query->where(WorkdayGender::REVIEW_KEY, true);

        /** @var iterable<mixed> $entries */
        $entries = $query->get();

        $people = [];

        foreach ($entries as $entry) {
            // An entry query returns only entries; the guard is for the static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: InstanceOfToTrue, ContinueToBreak
            if (! $entry instanceof Entry) {
                continue;
            }

            if (! $gender->isFlagged($entry)) {
                continue;
            }

            $id = $entry->id();

            // A queried entry always has a string id; the fallback only narrows the type for the static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            $people[] = ['id' => \is_string($id) ? $id : '', 'title' => self::displayTitle($entry)];
        }

        // Order by title so the list is stable between loads
        usort($people, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        $this->save(self::GENDER_OVERRIDES, $people);

        return \count($people);
    }

    /**
     * The saved duplicate clusters, or null before the first scan.
     *
     * @return array{scanned_at: string, items: list<array{confidence: string, signals: list<string>, ids: list<string>}>}|null
     */
    public function duplicates(): ?array
    {
        /** @var array{scanned_at: string, items: list<array{confidence: string, signals: list<string>, ids: list<string>}>}|null */
        return $this->read(self::DUPLICATES);
    }

    /**
     * The saved people with a gender override to review, or null before the first scan.
     *
     * @return array{scanned_at: string, items: list<array{id: string, title: string}>}|null
     */
    public function genderOverrides(): ?array
    {
        /** @var array{scanned_at: string, items: list<array{id: string, title: string}>}|null */
        return $this->read(self::GENDER_OVERRIDES);
    }

    /**
     * A person's display title, falling back to the slug and then the id.
     *
     * @param  Entry  $entry  The person entry
     */
    public static function displayTitle(Entry $entry): string
    {
        $title = $entry->value('title');

        if (\is_string($title) && $title !== '') {
            return $title;
        }

        $slug = $entry->slug();

        // An entry holds its slug as a non-empty string or null, so the comparison with an empty string cannot be told apart.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $hasSlug = \is_string($slug) && $slug !== '';

        return $hasSlug ? $slug : (\is_string($entry->id()) ? $entry->id() : '');
    }

    /**
     * Keep a result with the time it was made.
     *
     * @param  string  $name  The result's name
     * @param  list<array<string, mixed>>  $items  The result
     */
    private function save(string $name, array $items): void
    {
        Cache::forever(self::KEY_PREFIX.$name, ['scanned_at' => now()->toIso8601String(), 'items' => $items]);
    }

    /**
     * A saved result, or null when none has been saved or what is stored is not one.
     *
     * @param  string  $name  The result's name
     * @return array{scanned_at: string, items: list<mixed>}|null
     */
    private function read(string $name): ?array
    {
        $saved = Cache::get(self::KEY_PREFIX.$name);

        if (! \is_array($saved) || ! \is_string($saved['scanned_at'] ?? null) || ! \is_array($saved['items'] ?? null)) {
            return null;
        }

        /** @var array{scanned_at: string, items: list<mixed>} $saved */
        return $saved;
    }
}
