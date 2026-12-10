<?php

declare(strict_types=1);

// cspell:ignore vcard

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Support\PersonContactCard;

/** Download the current public card for a stable directory entry ID. */
final class PersonContactCardController
{
    public function __invoke(string $person, PersonContactCard $card): Response
    {
        $entry = Entries::find($person);
        abort_unless($entry instanceof Entry && $entry->collectionHandle() === PeopleCollection::handle()
            && PersonContactCard::isPublic($entry) && $entry->uri(), 404);

        $slug = $entry->slug();
        $filename = (is_string($slug) ? Str::slug($slug) : '') ?: 'contact';

        return response($card->render($entry), 200, [
            'Content-Type' => 'text/vcard; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.vcf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
