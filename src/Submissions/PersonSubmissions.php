<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Submissions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Statamic\Entries\Entry;
use Statamic\Revisions\Revision;
use UAMSWeb\Aether\People\Support\WorkdayManagedFields;

/**
 * Takes in the changes a person sends for their own `people` entry (UAMS-Web/uams-statamic#283).
 *
 * The changes wait in a working copy, which goes live only when an administrator publishes it. An
 * entry has one working copy, so while one is open a submission is held beside the entry rather
 * than mixed into an editor's work (UAMS-Web/uams-statamic-archive#3127).
 *
 * The caller of either method checks that the user may act on this entry, and the caller of `submit()`
 * that the values are valid and limited to the fields it asked about. The Workday-only fields are kept
 * as stored here, whoever is signed in.
 */
class PersonSubmissions
{
    public function __construct(
        private readonly PersonSubmissionStore $store,
        private readonly WorkdayManagedFields $workday,
    ) {}

    /**
     * Save a person's changes as a working copy of their entry, or hold them when that is not possible.
     *
     * @param  Entry  $entry  The person's entry, as stored.
     * @param  array<string, mixed>  $values  The submitted values, as the entry stores them.
     * @param  string  $by  The id of the user who sent them, or the empty string when not known.
     * @return PersonSubmission The submission, which says whether it is held.
     */
    public function submit(Entry $entry, array $values, string $by = ''): PersonSubmission
    {
        $submission = new PersonSubmission(
            id: (string) Str::ulid(),
            entryId: self::entryId($entry),
            by: $by,
            at: now()->toIso8601String(),
            held: true,
            values: $values,
        );

        // Stored before anything that can fail, so that what the person sent is never lost
        $this->store->put($submission);

        try {
            return $this->alone($entry, function () use ($entry, $submission): PersonSubmission {
                if (! $this->place($entry, $submission)) {
                    return $submission;
                }

                $placed = $submission->placed();
                $this->store->put($placed);

                return $placed;
            });
        } catch (AuthorizationException|LockTimeoutException) {
            // The editing scope refuses a working copy by a user who does not edit for the person's
            // organizations, which most people are not. An editor can still bring the submission in.
            return $submission;
        }
    }

    /**
     * Bring a held submission into a new working copy, on top of the entry as it is now.
     *
     * @param  Entry  $entry  The person's entry, as stored.
     * @param  string  $submissionId  The held submission's id.
     * @return bool False when it stays held, because the entry cannot take a working copy yet.
     *
     * @throws \InvalidArgumentException When the entry holds no such submission.
     * @throws AuthorizationException When the signed-in user does not edit for the person's organizations.
     */
    public function bringIn(Entry $entry, string $submissionId): bool
    {
        return $this->alone($entry, function () use ($entry, $submissionId): bool {
            $submission = $this->store->held(self::entryId($entry), $submissionId)
                ?? throw new \InvalidArgumentException("No held submission \"{$submissionId}\" for this person.");

            if (! $this->place($entry, $submission)) {
                return false;
            }

            $this->store->put($submission->placed());

            return true;
        });
    }

    /**
     * Whether an entry can take a submission as a working copy now.
     *
     * With revisions off the Control Panel ignores a working copy. On an unpublished entry it saves an
     * editor's changes to the entry and leaves the working copy, which publishing then puts back over
     * them. So a submission to either is held.
     *
     * @param  Entry  $entry  The person's entry, as stored.
     */
    public function takesWorkingCopy(Entry $entry): bool
    {
        return $entry->revisionsEnabled() && $entry->published() && ! $entry->hasWorkingCopy();
    }

    /**
     * Write a submission's values into a new working copy, when the entry can take one.
     *
     * @return bool Whether the working copy was saved.
     */
    private function place(Entry $entry, PersonSubmission $submission): bool
    {
        // Read again, since an editor may have published it while this waited for the lock
        $entry = $entry->fresh();

        if (! $entry instanceof Entry || ! $this->takesWorkingCopy($entry)) {
            return false;
        }

        /** @var Revision $copy */
        $copy = $entry->makeWorkingCopy();

        /** @var array{data: array<string, mixed>} $attributes */
        $attributes = $copy->attributes();

        // Checked here too, because the save listener holds only a signed-in editor to these fields
        $attributes['data'] = $this->workday->restore(
            [...$attributes['data'], ...$submission->values],
            $this->workday->storedData($entry),
        );

        $copy->attributes($attributes);
        $copy->user($submission->by);

        // Not true when a listener refuses the save
        return $copy->save() === true;
    }

    /**
     * Run a change to an entry's submissions while no other one runs, so that two that arrive together
     * cannot both see the entry without a working copy.
     *
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T
     */
    private function alone(Entry $entry, \Closure $change): mixed
    {
        // The two times, in seconds, only matter to two requests at once, which a test cannot stage reliably
        // owner: @joshdaugherty, review: 2027-01-27
        // @pest-mutate-ignore: IncrementInteger, DecrementInteger
        $lock = Cache::lock('aether-people:submissions:'.self::entryId($entry), 30);

        // owner: @joshdaugherty, review: 2027-01-27
        // @pest-mutate-ignore: IncrementInteger, DecrementInteger
        return $lock->block(10, $change);
    }

    /**
     * The entry's id, which every stored entry has.
     */
    private static function entryId(Entry $entry): string
    {
        /** @var string $id */
        $id = $entry->id();

        return $id;
    }
}
