<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\EditingScope;

use Illuminate\Auth\Access\AuthorizationException;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Events\RevisionSaving;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Revisions\Revision;

/**
 * Holds a working copy to the same editing-scope rules as a direct save (UAMS-Web/aether-people#293).
 *
 * Under revisions, a change to a published entry is written as a working copy, which
 * dispatches `RevisionSaving` and not `EntrySaving`, and publishing it saves the entry as the
 * publisher, normally an administrator whom neither save listener limits. This builds the entry
 * the working copy would publish and runs both save listeners on it. A synced field is compared
 * with the published file, so the change refused is the one publication would make.
 */
class EnforcePeopleScopeOnWorkingCopy
{
    public function __construct(
        protected EnforcePeopleEditingScope $editing,
        protected EnforcePeopleScopeOnProviderSync $sync
    ) {}

    /**
     * Abort the revision save when the entry it describes would be refused by a direct save.
     *
     * @throws AuthorizationException When the entry would fall out of scope, or would sync an out-of-scope entry
     */
    public function handle(RevisionSaving $event): void
    {
        /** @var Revision $revision */
        $revision = $event->revision;

        /** @var array{id: string} $attributes */
        $attributes = $revision->attributes();

        $published = EntryFacade::find($attributes['id']);

        // A revision of an entry that no longer exists publishes nothing
        if (! $published instanceof Entry) {
            return;
        }

        /** @var Entry $candidate */
        $candidate = $published->makeFromRevision($revision);
        $saving = new EntrySaving($candidate);

        $this->editing->handle($saving);
        $this->sync->handle($saving);
    }
}
