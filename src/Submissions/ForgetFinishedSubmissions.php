<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Submissions;

use Statamic\Entries\Entry;
use Statamic\Events\EntryDeleted;
use Statamic\Events\RevisionDeleted;
use Statamic\Revisions\Revision;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Drops the submissions that no longer wait for an editor (UAMS-Web/uams-statamic#283).
 *
 * One that sat in a working copy is finished when that is published or discarded, which both delete
 * the working copy. A held one stays until an editor brings it in, or until its entry is deleted.
 */
class ForgetFinishedSubmissions
{
    public function __construct(private readonly PersonSubmissionStore $store) {}

    /**
     * Drop the submissions of a `people` working copy that was deleted.
     */
    public function handleRevisionDeleted(RevisionDeleted $event): void
    {
        /** @var Revision $revision */
        $revision = $event->revision;

        /** @var string $key */
        $key = $revision->key();

        if (! $revision->isWorkingCopy() || ! str_starts_with($key, 'collections/'.PeopleCollection::handle().'/')) {
            return;
        }

        // A revision key ends in the entry's id
        $this->store->forgetPlaced(basename($key));
    }

    /**
     * Drop every submission of a `people` entry that was deleted.
     */
    public function handleEntryDeleted(EntryDeleted $event): void
    {
        /** @var Entry $entry */
        $entry = $event->entry;

        if ($entry->collectionHandle() !== PeopleCollection::handle()) {
            return;
        }

        /** @var string $id */
        $id = $entry->id();
        $this->store->forgetEntry($id);
    }
}
