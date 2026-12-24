<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Facades\Statamic\Fieldtypes\RowId;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Every use of a free-text field of study on a `people` entry, with its review (UAMS-Web/aether-people#423).
 *
 * The scan reads every people entry, so it never runs inside the request a page waits on twice in a row:
 * its result is cached and rebuilt after {@see self::CACHE_TTL} seconds or when a people entry is saved or
 * deleted ({@see self::forget()}). The review of each use is read from {@see FieldOfStudyReviewStore} after
 * the cache, so a review shows at once. The fields reviewed are a list, so another free-text field is one
 * entry in {@see self::FIELDS} (UAMS-Web/aether-people#426).
 */
class FieldOfStudyFreeTextUses
{
    /**
     * The education row fields reviewed, which are free-text counterparts of a term.
     *
     * @var list<string>
     */
    public const array FIELDS = ['field_of_study_free_text'];

    /** The cache key of the scan, versioned so a cached shape is never read after it changes. */
    public const string CACHE_KEY = 'field_of_study_free_text_uses.v1';

    /** Seconds the scan is cached for, as a safety net behind the invalidation on save and delete. */
    // PCOV attributes no coverage to a constant's initializer, so its mutants report untested, and no
    // test waits for the time to pass
    // @pest-mutate-ignore: IncrementInteger, DecrementInteger
    private const int CACHE_TTL = 300;

    /**
     * @param  FieldOfStudyReviewStore  $store  Where the reviews are kept.
     */
    public function __construct(private readonly FieldOfStudyReviewStore $store) {}

    /**
     * Drop the cached scan, as when a people entry is saved or deleted.
     */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Every use with its review, ordered by value and then person.
     *
     * @return list<array{entry_id: string, title: string, edit_url: string, row_id: string, field: string, value: string, degree: string, organization: string, status: ?string, by: string, at: string}>
     */
    public function uses(): array
    {
        $uses = [];

        foreach ($this->scan() as $use) {
            // A row with no id has no review, since the store refuses to record one without it
            $review = $this->store->review($use['entry_id'], $use['row_id'], $use['value']);

            $uses[] = $use + ['status' => $review['status'] ?? null, 'by' => $review['by'] ?? '', 'at' => $review['at'] ?? ''];
        }

        return $uses;
    }

    /**
     * The uses as they stand on the entries, from the cache when it is fresh.
     *
     * @return list<array{entry_id: string, title: string, edit_url: string, row_id: string, field: string, value: string, degree: string, organization: string}>
     */
    private function scan(): array
    {
        /** @var list<array{entry_id: string, title: string, edit_url: string, row_id: string, field: string, value: string, degree: string, organization: string}> */
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, $this->build(...));
    }

    /**
     * Read every people entry for its education rows with a free-text value.
     *
     * @return list<array{entry_id: string, title: string, edit_url: string, row_id: string, field: string, value: string, degree: string, organization: string}>
     */
    private function build(): array
    {
        $handle = RowId::handle();
        $uses = [];

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());

        /** @var iterable<mixed> $entries */
        $entries = $query->get();

        foreach ($entries as $entry) {
            // An entry query returns only entries; the guard is for the static analysis
            // @pest-mutate-ignore: InstanceOfToTrue, ContinueToBreak
            if (! $entry instanceof Entry) {
                continue;
            }

            $education = $entry->get('education');

            foreach (\is_array($education) ? $education : [] as $row) {
                if (! \is_array($row)) {
                    continue;
                }

                foreach (self::FIELDS as $field) {
                    $value = $row[$field] ?? null;

                    // FIELDS holds one field today, so a break would skip nothing; a second field is where it matters
                    // @pest-mutate-ignore: ContinueToBreak
                    if (! \is_string($value) || trim($value) === '') {
                        continue;
                    }

                    $id = $row[$handle] ?? null;

                    $uses[] = [
                        'entry_id' => $this->text($entry->id()),
                        'title' => $this->title($entry),
                        'edit_url' => $this->text($entry->editUrl()),
                        'row_id' => \is_string($id) ? $id : '',
                        'field' => $field,
                        'value' => trim($value),
                        'degree' => $this->degree($row),
                        'organization' => $this->organization($row['organization'] ?? null),
                    ];
                }
            }
        }

        usort($uses, static fn (array $a, array $b): int => [strtolower($a['value']), strtolower($a['title'])] <=> [strtolower($b['value']), strtolower($b['title'])]);

        return $uses;
    }

    /**
     * The degree a row names: its free text, or else the slug of its degree term.
     *
     * @param  array<mixed>  $row  The education row.
     */
    private function degree(array $row): string
    {
        $free = $row['degree_free_text'] ?? null;

        if (\is_string($free) && trim($free) !== '') {
            return trim($free);
        }

        $term = $row['activity'] ?? null;
        $term = \is_array($term) ? ($term[0] ?? null) : $term;

        return \is_string($term) ? Str::after($term, '::') : '';
    }

    /**
     * The title of the organization entry a row names, or the empty string.
     */
    private function organization(mixed $reference): string
    {
        $id = \is_array($reference) ? ($reference[0] ?? null) : $reference;
        $entry = \is_string($id) ? EntryFacade::find($id) : null;

        return $entry instanceof Entry ? $this->title($entry) : '';
    }

    /**
     * The title of an entry, falling back to its slug and then its id.
     */
    private function title(Entry $entry): string
    {
        $title = $entry->value('title');

        if (\is_string($title) && $title !== '') {
            return $title;
        }

        return $this->text($entry->slug());
    }

    /**
     * The value when it is a string, and otherwise the empty string.
     */
    private function text(mixed $value): string
    {
        // Each value read here (an entry's id, slug and edit URL) is a string, so the fallback is a type guard
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($value) ? $value : '';
    }
}
