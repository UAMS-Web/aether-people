<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Folds the nickname, the pronunciation and the display format that a `people` entry keeps in fields of
 * their own into its `person_name` (UAMS-Web/aether-people#601, decided on UAMS-Web/aether-people#598).
 *
 * The folded name is the one `PersonNameComposite::fromData()` already reads, so every printed name stays the
 * same. An entry that holds none of the three fields is left alone, so a second run changes nothing. An entry
 * that holds one of them and no `person_name` has nothing to fold them into, so it is left as it is and
 * reported. Entries are saved without events: no value that decides eligibility changes.
 */
final class NameFieldMover
{
    /**
     * Fold the separate fields of every person, in every site.
     *
     * @param  bool  $dryRun  Report the people that would change and write nothing
     * @return array{moved: list<string>, unmoved: list<string>}
     */
    public function move(bool $dryRun): array
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', PeopleCollection::handle());

        /** @var iterable<mixed> $entries */
        $entries = $query->get();

        $moved = [];
        $unmoved = [];

        foreach ($entries as $entry) {
            // An entry query returns only entries; the guard is for the static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: InstanceOfToTrue, ContinueToBreak
            if (! $entry instanceof Entry) {
                continue;
            }

            /** @var Collection<array-key, mixed> $stored */
            $stored = $entry->data();
            $data = $stored->all();
            /** @var string $id */
            $id = $entry->id();
            $folded = PersonNameComposite::fold($data);

            if ($folded === null) {
                // Report a person whose separate fields could not be folded
                if ($this->holdsSeparateField($data)) {
                    $unmoved[] = $id;
                }

                continue;
            }

            $moved[] = $id;

            if ($dryRun) {
                continue;
            }

            $entry->data($folded);
            $entry->saveQuietly();
        }

        return ['moved' => $moved, 'unmoved' => $unmoved];
    }

    /**
     * Whether the data holds at least one of the separate fields.
     *
     * @param  array<array-key, mixed>  $data  The entry's data as stored
     */
    private function holdsSeparateField(array $data): bool
    {
        return array_any(PersonNameComposite::siblingHandles(), fn (string $handle): bool => \array_key_exists($handle, $data));
    }
}
