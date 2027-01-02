<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Duplicates;

use Statamic\Entries\Entry;
use Statamic\Events\EntryDeleted;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Drops the marks that name a person once their entry is deleted (UAMS-Web/aether-people#548).
 */
class ForgetNotDuplicateMarks
{
    public function __construct(private readonly NotDuplicateMarks $marks) {}

    /**
     * Drop every mark that names the deleted person.
     */
    public function handle(EntryDeleted $event): void
    {
        $entry = $event->entry;

        // The event of a deleted entry always carries an entry, so the type check only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: InstanceOfToTrue
        if (! $entry instanceof Entry || $entry->collectionHandle() !== PeopleCollection::handle()) {
            return;
        }

        $id = $entry->id();

        if (\is_string($id)) {
            $this->marks->forgetEntry($id);
        }
    }
}
