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
        $path = $this->path($submission->entryId, $submission->id);

        File::ensureDirectoryExists(\dirname($path));
        // Written whole or not at all, so a read at the same moment never sees half a file
        File::replace($path, json_encode($submission, JSON_THROW_ON_ERROR));
    }

    /**
     * An entry's submissions, oldest first.
     *
     * A file that cannot be read is logged and left out, so that it blocks neither the others nor the
     * publishing of the entry. It stays on disk.
     *
     * @param  string  $entryId  The entry they are for.
     * @return list<PersonSubmission>
     */
    public function forEntry(string $entryId): array
    {
        // `glob` sorts by name, and a submission's id sorts by when it arrived
        /** @var list<string> $paths */
        $paths = File::glob($this->entryDirectory($entryId).'/*.json');

        $submissions = [];

        foreach ($paths as $path) {
            try {
                $submissions[] = self::read($path);
            } catch (\JsonException $exception) {
                report(new \RuntimeException("The submission file {$path} cannot be read.", previous: $exception));
            }
        }

        return $submissions;
    }

    /**
     * One held submission of an entry, or null when it is not waiting.
     *
     * @param  string  $entryId  The entry it is for.
     * @param  string  $submissionId  The submission's id.
     */
    public function held(string $entryId, string $submissionId): ?PersonSubmission
    {
        $path = $this->path($entryId, $submissionId);

        if (! File::exists($path)) {
            return null;
        }

        $submission = self::read($path);

        return $submission->held ? $submission : null;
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
                File::delete($this->path($entryId, $submission->id));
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
     * Read one submission's file.
     *
     * @throws \JsonException When the file is damaged
     */
    private static function read(string $path): PersonSubmission
    {
        /** @var array{id: string, entryId: string, by: string, at: string, held: bool, values: array<string, mixed>} $stored */
        $stored = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return new PersonSubmission(...$stored);
    }

    /**
     * The file holding one submission.
     */
    private function path(string $entryId, string $submissionId): string
    {
        return $this->entryDirectory($entryId).'/'.self::token($submissionId).'.json';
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
