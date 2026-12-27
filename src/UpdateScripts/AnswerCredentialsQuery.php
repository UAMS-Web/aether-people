<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\UpdateScripts;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\UpdateScripts\UpdateScript;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Answers yes to `credentials_query` on every `people` entry that already holds credentials
 * (UAMS-Web/uams-statamic#271).
 *
 * The Control Panel shows `credentials` only when the answer is yes, so without this a person whose
 * credentials were stored before the question existed would show none there. An entry with no credentials
 * stays unanswered, because an empty value does not say that the person holds none.
 *
 * Statamic finds the script in this folder by itself and runs it after an update of this package. To run
 * it by hand, use `php please updates:run 0.28.1 --package=uams-web/aether-people`: the command
 * needs a version to update from, and any version runs this script. It is safe to run again: an entry with
 * an answer is left as it is. The entries are saved without events, because the answer changes nothing a
 * listener refreshes.
 */
final class AnswerCredentialsQuery extends UpdateScript
{
    /**
     * Run on every update, since the script finds its own work: an entry it has answered is not changed again.
     *
     * @param  string  $newVersion  The version being updated to
     * @param  string  $oldVersion  The version being updated from
     */
    #[\Override]
    public function shouldUpdate($newVersion, $oldVersion): bool
    {
        return true;
    }

    /**
     * Answer the question on every entry that holds credentials and has no answer.
     */
    #[\Override]
    public function update(): void
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();

        // Read every person of every site, since each localization can carry its own copy
        $query->where('collection', PeopleCollection::handle());

        /** @var iterable<mixed> $entries */
        $entries = $query->get();

        foreach ($entries as $entry) {
            // An entry query returns only entries; the guard is for the static analysis.
            // owner: @joshdaugherty, review: 2027-01-22
            // @pest-mutate-ignore: InstanceOfToTrue, ContinueToBreak
            if (! $entry instanceof Entry) {
                continue;
            }

            /** @var Collection<array-key, mixed> $stored */
            $stored = $entry->data();

            // Leave an answer as it is, and leave a person with no credentials unanswered
            if ($stored->get('credentials_query') !== null || blank($stored->get('credentials'))) {
                continue;
            }

            $entry->data($stored->put('credentials_query', true)->all());
            $entry->saveQuietly();
        }
    }
}
