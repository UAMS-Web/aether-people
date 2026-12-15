<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Contracts\OrganizationDisplayName;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubResolver;
use UAMSWeb\Aether\People\Organizations\OrganizationPublicLabelService;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;

/**
 * What the provider wires for the `organizations` collection it serves (#183): the contracts bound to
 * the add-on's own implementations, including the two `aether-shared` hub contracts (#213), and the computeds it registers on the collection.
 *
 * @command  vendor/bin/pest tests/Integration/OrganizationsProviderWiringTest.php
 */
it('binds the department hub roster contract to the add-on implementation', function (): void {
    expect(app(DepartmentHubRoster::class))->toBeInstanceOf(DepartmentHubPeopleRoster::class);
});

it('binds the shared organization lookup contract to the department hub resolver', function (): void {
    expect(app(DepartmentHubOrganizationLookup::class))->toBeInstanceOf(DepartmentHubResolver::class);
});

it('binds the shared people lookup contract to the department hub roster', function (): void {
    expect(app(DepartmentHubPeopleLookup::class))->toBeInstanceOf(DepartmentHubPeopleRoster::class);
});

it('binds the organization display name contract to the add-on implementation', function (): void {
    expect(app(OrganizationDisplayName::class))->toBeInstanceOf(OrganizationPublicLabelService::class);
});

it('registers each organizations computed from the provider', function (string $handle): void {
    expect(Collection::getComputedCallbacks('organizations')->keys()->all())->toContain($handle);
})->with([
    'the effective public label' => ['resolved_public_label'],
    'the composed title' => ['title'],
    'service line members' => ['service_line_members'],
    'academic department residents' => ['academic_department_residents'],
    'academic department fellows' => ['academic_department_fellows'],
    'department leadership' => ['department_leadership'],
    'department people' => ['department_people'],
]);

// Scratch change: the changed-tests report should list this file.
