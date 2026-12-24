<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Facades\File;

/**
 * The review state of each free-text field of study, kept apart from the entry
 * (UAMS-Web/aether-people#424 decided on a separate store; UAMS-Web/aether-people#443 settles the key).
 *
 * A review is keyed by entry id and education row id, and carries a hash of the value that was
 * reviewed. The row id is the `id` Statamic's replicator writes on every row it saves, and
 * the importer writes one on every education row it creates (8 random characters), so a row keeps its key
 * when the rows are reordered, added to or removed. A review whose stored hash no longer matches
 * the row's current value reads as unreviewed, so a changed value is reviewed again.
 *
 * Each entry has its own file under the store's directory, so saving one review rewrites
 * only that entry's reviews, and deleting an entry removes exactly one file.
 */
class FieldOfStudyReviewStore
{
    /** The directory under `storage/` the store uses when none is given. */
    private const string DEFAULT_PATH = 'statamic/aether-people/field-of-study-reviews';

    /**
     * @param  ?string  $directory  Where the per-entry files live, or null for the default under `storage/`.
     */
    public function __construct(private readonly ?string $directory = null) {}

    /**
     * Record a review of one row's value.
     *
     * @param  string  $entryId  The entry the row belongs to.
     * @param  string  $rowId  The education row's `id`.
     * @param  string  $value  The free-text field of study that was reviewed.
     * @param  string  $status  What the review decided, such as `approved` or `dismissed`.
     * @param  string  $by  The id of the user who made the review, or the empty string when not known.
     * @param  string  $at  When the review was made, as an ISO 8601 time, or the empty string when not known.
     */
    public function record(string $entryId, string $rowId, string $value, string $status, string $by = '', string $at = ''): void
    {
        // A row with no id has no key to find its review by
        if ($rowId === '') {
            throw new \InvalidArgumentException('A review needs the education row id, got an empty one.');
        }

        $reviews = $this->read($entryId);
        $reviews[$rowId] = ['hash' => self::hash($value), 'status' => $status, 'by' => $by, 'at' => $at];

        $this->write($entryId, $reviews);
    }

    /**
     * The status of a row's review, or null when it was never reviewed or its value has changed since.
     *
     * @param  string  $entryId  The entry the row belongs to.
     * @param  string  $rowId  The education row's `id`.
     * @param  string  $currentValue  The row's free-text field of study now.
     */
    public function status(string $entryId, string $rowId, string $currentValue): ?string
    {
        return $this->review($entryId, $rowId, $currentValue)['status'] ?? null;
    }

    /**
     * A row's review with who made it and when, or null when it was never reviewed or its value has changed since.
     *
     * @param  string  $entryId  The entry the row belongs to.
     * @param  string  $rowId  The education row's `id`.
     * @param  string  $currentValue  The row's free-text field of study now.
     * @return array{status: string, by: string, at: string}|null
     */
    public function review(string $entryId, string $rowId, string $currentValue): ?array
    {
        $review = $this->read($entryId)[$rowId] ?? null;

        // A review of another value does not carry over
        if ($review === null || $review['hash'] !== self::hash($currentValue)) {
            return null;
        }

        return ['status' => $review['status'], 'by' => $review['by'] ?? '', 'at' => $review['at'] ?? ''];
    }

    /**
     * Clear a row's review, so the row reads as unreviewed again.
     *
     * @param  string  $entryId  The entry the row belongs to.
     * @param  string  $rowId  The education row's `id`.
     */
    public function clear(string $entryId, string $rowId): void
    {
        $reviews = $this->read($entryId);
        unset($reviews[$rowId]);

        $reviews === [] ? $this->forgetEntry($entryId) : $this->write($entryId, $reviews);
    }

    /**
     * Drop every review of an entry, as when the entry is deleted.
     *
     * @param  string  $entryId  The entry whose reviews go.
     */
    public function forgetEntry(string $entryId): void
    {
        File::delete($this->path($entryId));
    }

    /**
     * Keep only the reviews of rows the entry still has, as when rows are removed on a save.
     *
     * @param  string  $entryId  The entry whose reviews are trimmed.
     * @param  list<string>  $liveRowIds  The `id` of each education row the entry holds now.
     */
    public function pruneToRows(string $entryId, array $liveRowIds): void
    {
        $reviews = $this->read($entryId);
        $kept = array_intersect_key($reviews, array_flip($liveRowIds));

        // Nothing to drop
        if (\count($kept) === \count($reviews)) {
            return;
        }

        $kept === [] ? $this->forgetEntry($entryId) : $this->write($entryId, $kept);
    }

    /**
     * The hash that stands for a value. Surrounding whitespace is not part of the value.
     */
    private static function hash(string $value): string
    {
        return hash('sha256', trim($value));
    }

    /**
     * The reviews stored for an entry, keyed by row id.
     *
     * @return array<string, array{hash: string, status: string, by?: string, at?: string}>
     */
    private function read(string $entryId): array
    {
        $path = $this->path($entryId);

        if (! File::exists($path)) {
            return [];
        }

        /** @var array<string, array{hash: string, status: string, by?: string, at?: string}> */
        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, array{hash: string, status: string, by?: string, at?: string}>  $reviews
     */
    private function write(string $entryId, array $reviews): void
    {
        $path = $this->path($entryId);
        File::ensureDirectoryExists(\dirname($path));
        // The exclusive lock only matters to two writers at once, which a test cannot stage reliably
        // @pest-mutate-ignore: TrueToFalse
        File::put($path, json_encode($reviews, JSON_THROW_ON_ERROR), true);
    }

    /**
     * The file holding an entry's reviews. An id that is not a plain token cannot name a file.
     */
    private function path(string $entryId): string
    {
        if (preg_match('/^[A-Za-z0-9._-]+$/', $entryId) !== 1 || str_starts_with($entryId, '.')) {
            throw new \InvalidArgumentException("An entry id must be a plain token to name its review file, got \"{$entryId}\".");
        }

        return ($this->directory ?? storage_path(self::DEFAULT_PATH)).'/'.$entryId.'.json';
    }
}
