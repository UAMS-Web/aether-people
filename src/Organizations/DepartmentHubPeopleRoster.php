<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Organizations;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use UAMSWeb\Aether\People\ComputedFields\DepartmentHub\DepartmentHubPeopleComputedValues;
use UAMSWeb\Aether\People\Contracts\DepartmentHubMembership;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;

/**
 * The host's department hubs, as `uams-web/aether-people`'s org-derived lenses read them.
 *
 * Organizations and their hub sites stay in the site (#281), so the site binds the
 * add-on's `DepartmentHubRoster` contract to this class. It joins the two site classes
 * the org-role lens gate used before the move: `DepartmentHubResolver` maps a site to
 * its `organizations` entry, and `DepartmentHubPeopleComputedValues` derives that
 * organization's roster.
 *
 * It is also the implementation of `aether-shared`'s `DepartmentHubPeopleLookup`, which the add-on binds
 * to it (UAMS-Web/aether-people#213).
 */
final readonly class DepartmentHubPeopleRoster implements DepartmentHubMembership, DepartmentHubPeopleLookup, DepartmentHubRoster
{
    /**
     * Create the roster over the site's hub resolver and roster computeds.
     *
     * @param  DepartmentHubResolver  $hubs  Maps a hub site to its `organizations` entry.
     * @param  DepartmentHubPeopleComputedValues  $roster  Derives an organization's people roster.
     */
    public function __construct(
        private DepartmentHubResolver $hubs,
        private DepartmentHubPeopleComputedValues $roster,
    ) {}

    /**
     * The `organizations` entry a hub site maps to.
     *
     * @param  string  $siteHandle  The handle of the site being rendered.
     * @return Entry|null The organization, or null when the site is not an opt-in hub.
     */
    #[\Override]
    public function organization(string $siteHandle): ?Entry
    {
        return $this->hubs->organization($siteHandle);
    }

    /**
     * The people in an organization's derived roster (leadership and mapped members).
     *
     * @param  Entry  $organization  The organization returned by `organization()`.
     * @return EntryCollection<int, Entry> The roster's `people` entries.
     */
    #[\Override]
    public function resolvePeople(Entry $organization): EntryCollection
    {
        return $this->roster->resolvePeople($organization);
    }

    /**
     * Whether a person is in the roster `resolvePeople()` returns, read without building it.
     *
     * @param  Entry  $organization  The organization returned by `organization()`.
     * @param  string  $personId  The id of the `people` entry.
     */
    #[\Override]
    public function hasPerson(Entry $organization, string $personId): bool
    {
        return $this->roster->hasPerson($organization, $personId);
    }

    /**
     * The people holding a mapped leadership role in an organization, a narrower roster than `resolvePeople()`.
     *
     * @param  Entry  $organization  The organization returned by `organization()`.
     * @return EntryCollection<int, Entry> The leadership `people` entries.
     */
    #[\Override]
    public function resolveLeadership(Entry $organization): EntryCollection
    {
        return $this->roster->resolveLeadership($organization);
    }
}
