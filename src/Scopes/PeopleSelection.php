<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Scopes;

use Illuminate\Support\Str;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Entry;
use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Query scope applying the people an editor includes in or excludes from a People block (UAMS-Web/aether-people#517).
 *
 * A person is chosen in two ways: picked in the Control Panel, which stores the entry ID, or named by the
 * WordPress number an import stores, which an imported person carries in the entry ID
 * (`<slug>-<number>-<random text>`). A value that matches no person is ignored, so it never empties a list.
 */
class PeopleSelection extends Scope
{
    /**
     * Narrow the query to the included people, then leave out the excluded ones.
     *
     * @param  Builder  $query  Entry query builder for the people collection
     * @param  array<string, mixed>  $values  Tag parameters: `selected_people` and `excluded_people` hold entry
     *                                        IDs, `selected_numbers` and `excluded_numbers` WordPress numbers
     */
    public function apply(
        $query,
        $values
    ): void {
        // Resolve each choice to the entry IDs of people who exist
        $selected = $this->people($values['selected_people'] ?? null, $values['selected_numbers'] ?? null);
        $excluded = $this->people($values['excluded_people'] ?? null, $values['excluded_numbers'] ?? null);

        // With nobody to include, the list keeps everyone the other constraints allow
        if ($selected !== []) {
            $query->whereIn('id', $selected);
        }

        $query->whereNotIn('id', $excluded);
    }

    /**
     * The entry IDs of the people that picked IDs and stored WordPress numbers name.
     *
     * @param  mixed  $ids  Entry IDs from the picker
     * @param  mixed  $numbers  A number, or numbers separated by commas
     * @return list<string> Entry IDs of existing people
     */
    private function people(
        mixed $ids,
        mixed $numbers
    ): array {
        $ids = $this->values($ids);

        // `0` is the fields' default and means nobody was named
        // An empty number matches no person, since no entry ID yields one, so keeping it changes only whether the query runs.
        // owner: @joshdaugherty, review: 2027-01-27
        // @pest-mutate-ignore: RemoveArrayItem, EmptyStringToNotEmpty
        $numbers = array_filter($this->values($numbers), static fn (string $number): bool => ! in_array($number, ['', '0'], true));

        $found = [];

        // Most blocks choose nobody, so they cost no query
        if ($ids !== [] || $numbers !== []) {
            /** @var EntryQueryBuilder $query */
            $query = Entry::query();

            $query->where('collection', PeopleCollection::handle());

            /** @var EntryCollection<int, \Statamic\Entries\Entry> $people */
            $people = $query->get();

            foreach ($people as $person) {
                $id = $person->id();

                if (is_string($id) && (in_array($id, $ids, true) || in_array($this->number($id), $numbers, true))) {
                    $found[] = $id;
                }
            }
        }

        return $found;
    }

    /**
     * The parts of a list, a comma-separated string or a single number.
     *
     * @param  mixed  $value  The stored value
     * @return array<int, string> Its parts, trimmed
     */
    private function values(mixed $value): array
    {
        $parts = [];

        foreach (is_array($value) ? $value : [$value] as $item) {
            if (is_string($item) || is_int($item)) {
                array_push($parts, ...explode(',', (string) $item));
            }
        }

        return array_map(trim(...), $parts);
    }

    /**
     * The WordPress number an imported person carries in the entry ID.
     *
     * @param  string  $id  The entry ID
     * @return ?string The number, or null for a person created in Statamic
     */
    private function number(string $id): ?string
    {
        // A generated UUID can end like an imported ID, and holds no WordPress number
        if (Str::isUuid($id) || preg_match('/-(\d+)-[a-zA-Z0-9]+$/', $id, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
