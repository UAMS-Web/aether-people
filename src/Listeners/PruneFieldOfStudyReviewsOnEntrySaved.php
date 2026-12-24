<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Listeners;

use Facades\Statamic\Fieldtypes\RowId;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaved;
use UAMSWeb\Aether\People\Support\FieldOfStudyFreeTextUses;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Drops the free-text field of study reviews of an education row a saved people entry no longer holds
 * (UAMS-Web/aether-people#443). A row whose value changed keeps its stored review until it is
 * read, when the value check treats it as unreviewed.
 */
class PruneFieldOfStudyReviewsOnEntrySaved
{
    /**
     * @param  FieldOfStudyReviewStore  $store  Where the reviews are kept.
     */
    public function __construct(private readonly FieldOfStudyReviewStore $store) {}

    /**
     * Keep only the reviews of the rows the saved entry still has.
     *
     * @param  EntrySaved  $event  Statamic entry save event carrying the entry.
     */
    public function handle(EntrySaved $event): void
    {
        /** @var Entry $entry */
        $entry = $event->entry;
        $entryId = $entry->id();

        if ($entry->collectionHandle() !== PeopleCollection::handle() || ! \is_string($entryId)) {
            return;
        }

        // The list of uses reads this entry's rows, so it is rebuilt on the next read
        FieldOfStudyFreeTextUses::forget();

        $handle = RowId::handle();
        $education = $entry->get('education');
        $rowIds = [];

        foreach (\is_array($education) ? $education : [] as $row) {
            $id = \is_array($row) ? ($row[$handle] ?? null) : null;

            if (\is_string($id)) {
                $rowIds[] = $id;
            }
        }

        $this->store->pruneToRows($entryId, $rowIds);
    }
}
