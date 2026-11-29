<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Contracts;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;

/**
 * What the org-derived people lenses need from the department hubs.
 *
 * The add-on owns the `organizations` collection and binds `DepartmentHubPeopleRoster` to this contract
 * itself (UAMS-Web/aether-people#183), so a host binds nothing. The hub sites stay in the host: a site
 * is a hub when its `uams_multisite_settings` global names a `department_organization`.
 */
interface DepartmentHubRoster
{
    /**
     * The `organizations` entry a hub site maps to.
     *
     * @param  string  $siteHandle  The handle of the site being rendered.
     * @return Entry|null The organization, or null when the site is not an opt-in hub.
     */
    public function organization(string $siteHandle): ?Entry;

    /**
     * The people in an organization's derived roster (leadership and mapped members).
     *
     * @param  Entry  $organization  The organization returned by {@see self::organization()}.
     * @return EntryCollection<int, Entry> The roster's `people` entries.
     */
    public function resolvePeople(Entry $organization): EntryCollection;
}
