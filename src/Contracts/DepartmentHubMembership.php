<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Contracts;

use Statamic\Entries\Entry;

/**
 * Tells whether one person is in an organization's roster, without building the roster.
 *
 * A {@see DepartmentHubRoster} may implement this too. The org-derived lenses then ask about the one person a
 * page shows, and read the whole roster only when the bound roster does not implement it
 * (UAMS-Web/aether-people#505).
 */
interface DepartmentHubMembership
{
    /**
     * Whether a person is in the roster that {@see DepartmentHubRoster::resolvePeople()} returns.
     *
     * @param  Entry  $organization  The organization returned by {@see DepartmentHubRoster::organization()}.
     * @param  string  $personId  The id of the `people` entry.
     * @return bool True when the roster holds the person.
     */
    public function hasPerson(Entry $organization, string $personId): bool;
}
