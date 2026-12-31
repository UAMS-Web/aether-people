<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Http\Controllers\CP\CpController;
use UAMSWeb\Aether\People\Lenses\PersonPublicPages;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Lists the public pages of one saved person for the Public pages field of the entry editor
 * (UAMS-Web/aether-people#551).
 *
 * Read only: the rows describe the entry as saved, and nothing is written. An editor who may not view the entry
 * gets no rows.
 */
class PublicPagesController extends CpController
{
    /**
     * The rows for the person with the given entry id, or 404 when no person has that id and 403 when the editor may not view it.
     */
    public function __invoke(string $person, PersonPublicPages $pages): JsonResponse
    {
        $entry = EntryFacade::find($person);

        if (! $entry instanceof Entry || $entry->collectionHandle() !== PeopleCollection::handle()) {
            abort(404);
        }

        $this->authorize('view', $entry);

        return response()->json(['rows' => $pages->rows($entry)]);
    }
}
