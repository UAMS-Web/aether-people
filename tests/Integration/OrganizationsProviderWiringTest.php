<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Contracts\OrganizationDisplayName;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\OrganizationPublicLabelService;

/**
 * What the provider wires for the `organizations` collection it serves (#183): the two contracts bound to
 * the add-on's own implementations, and the computeds it registers on the collection.
 *
 * @command  vendor/bin/pest tests/Integration/OrganizationsProviderWiringTest.php
 */
it('binds the department hub roster contract to the add-on implementation', function (): void {
    expect(app(DepartmentHubRoster::class))->toBeInstanceOf(DepartmentHubPeopleRoster::class);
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
