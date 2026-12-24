<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\EntryDeleted;
use UAMSWeb\Aether\People\Support\FieldOfStudyFreeTextUses;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Drops the free-text field of study reviews of a people entry that was deleted, so the store keeps no
 * review of an entry that no longer exists (UAMS-Web/aether-people#443).
 */
class ForgetFieldOfStudyReviewsOnEntryDeleted
{
    /**
     * @param  FieldOfStudyReviewStore  $store  Where the reviews are kept.
     */
    public function __construct(private readonly FieldOfStudyReviewStore $store) {}

    /**
     * Forget the deleted entry's reviews when it is a people entry.
     *
     * @param  EntryDeleted  $event  Statamic entry delete event carrying the entry.
     */
    public function handle(EntryDeleted $event): void
    {
        /** @var Entry $entry */
        $entry = $event->entry;

        if ($entry->collectionHandle() !== PeopleCollection::handle()) {
            return;
        }

        // The list of uses held this entry's rows, so it is rebuilt on the next read
        FieldOfStudyFreeTextUses::forget();

        $id = $entry->id();

        if (\is_string($id)) {
            $this->store->forgetEntry($id);
        }
    }
}
