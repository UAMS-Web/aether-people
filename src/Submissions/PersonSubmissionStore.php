<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Submissions;

use Illuminate\Support\Facades\File;

/**
 * The submissions waiting for an editor, kept apart from the entries (UAMS-Web/uams-statamic#283).
 *
 * Each submission is a file of its own under its entry's directory, so two that arrive together
 * cannot overwrite each other.
 */
class PersonSubmissionStore
{
    /** The directory under `storage/` the store uses when none is given. */
    private const string DEFAULT_PATH = 'statamic/aether-people/submissions';

    /**
     * @param  ?string  $directory  Where the per-entry directories live, or null for the default under `storage/`.
     */
    public function __construct(private readonly ?string $directory = null) {}

    /**
     * Save a submission, replacing its earlier state.
     */
    public function put(PersonSubmission $submission): void
    {
        $path = $this->entryDirectory($submission->entryId).'/'.self::token($submission->id).'.json';

        File::ensureDirectoryExists(\dirname($path));
        File::put($path, json_encode($submission, JSON_THROW_ON_ERROR));
    }

    /**
     * An entry's submissions, oldest first.
     *
     * @param  string  $entryId  The entry they are for.
     * @return list<PersonSubmission>
     */
    public function forEntry(string $entryId): array
    {
        // `glob` sorts by name, and a submission's id sorts by when it arrived
        /** @var list<string> $paths */
        $paths = File::glob($this->entryDirectory($entryId).'/*.json');

        return array_map(self::read(...), $paths);
    }

    /**
     * One held submission of an entry, or null when it is not waiting.
     *
     * @param  string  $entryId  The entry it is for.
     * @param  string  $submissionId  The submission's id.
     */
    public function held(string $entryId, string $submissionId): ?PersonSubmission
    {
        return array_find(
            $this->forEntry($entryId),
            static fn (PersonSubmission $submission): bool => $submission->held && $submission->id === $submissionId,
        );
    }

    /**
     * Drop the submissions that sat in an entry's working copy, once that is published or discarded.
     *
     * @param  string  $entryId  The entry whose working copy is gone.
     */
    public function forgetPlaced(string $entryId): void
    {
        foreach ($this->forEntry($entryId) as $submission) {
            if (! $submission->held) {
                File::delete($this->entryDirectory($entryId).'/'.$submission->id.'.json');
            }
        }
    }

    /**
     * Drop every submission of an entry, as when the entry is deleted.
     *
     * @param  string  $entryId  The entry whose submissions go.
     */
    public function forgetEntry(string $entryId): void
    {
        File::deleteDirectory($this->entryDirectory($entryId));
    }

    /**
     * Read one submission's file. A damaged file throws, so that it is never taken for no submission.
     */
    private static function read(string $path): PersonSubmission
    {
        /** @var array{id: string, entryId: string, by: string, at: string, held: bool, values: array<string, mixed>} $stored */
        $stored = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return new PersonSubmission(...$stored);
    }

    /**
     * The directory holding an entry's submissions.
     */
    private function entryDirectory(string $entryId): string
    {
        return ($this->directory ?? storage_path(self::DEFAULT_PATH)).'/'.self::token($entryId);
    }

    /**
     * An id that may name a file or directory. Anything but a plain token could name one elsewhere.
     */
    private static function token(string $id): string
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $id) !== 1) {
            throw new \InvalidArgumentException("An id must be a plain token to name a submission file, got \"{$id}\".");
        }

        return $id;
    }
}
