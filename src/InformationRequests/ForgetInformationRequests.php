<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

use Statamic\Entries\Entry;
use Statamic\Events\EntryDeleted;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Drops the requests sent to a person once their entry is deleted (UAMS-Web/aether-people#486).
 */
class ForgetInformationRequests
{
    public function __construct(private readonly InformationRequestStore $store) {}

    /**
     * Drop the deleted person's requests.
     */
    public function handle(EntryDeleted $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || $entry->collectionHandle() !== PeopleCollection::handle()) {
            return;
        }

        $id = $entry->id();

        if (\is_string($id)) {
            $this->store->forgetEntry($id);
        }
    }
}
