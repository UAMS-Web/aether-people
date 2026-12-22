<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Scopes\ResidentAcademicUnit;
use UAMSWeb\Aether\People\Support\ResidentAcademicUnitRoles;

covers(ResidentAcademicUnit::class);

/**
 * The resident's `department` input offers exactly the four roles Josh chose (UAMS-Web/aether-people#417).
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/ResidentAcademicUnitScopeTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('resident-academic-unit-scope');
    Collection::make('organizations')->save();

    foreach ([...ResidentAcademicUnitRoles::OFFERED_ROLES, 'college', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'brand', 'institute', 'program', 'department_clinical', 'service_line'] as $role) {
        roleTitleScopeUnitEntry($role, 'organizations', ['organization_role' => $role]);
    }

    roleTitleScopeUnitEntry('no-role', 'organizations');
});

/**
 * The unit ids the scope offers, in a stable order.
 *
 * @return list<string>
 */
function residentAcademicOffered(): array
{
    $query = mustBe(EntryQueryBuilder::class, Entry::query(), 'the entry query');
    $query->where('collection', 'organizations');
    (new ResidentAcademicUnit)->apply($query, ['queryScopes' => ['resident_academic_unit']]);

    $ids = [];
    foreach (mustBe(IlluminateCollection::class, $query->get(), 'the offered entries') as $entry) {
        $id = mustBe(StatamicEntry::class, $entry, 'an offered entry')->id();
        $ids[] = \is_string($id) ? $id : '';
    }

    sort($ids);

    return $ids;
}

it('offers exactly the four roles, a residency program and a campus included', function (): void {
    $expected = ResidentAcademicUnitRoles::OFFERED_ROLES;
    sort($expected);

    expect(ResidentAcademicUnitRoles::OFFERED_ROLES)->toHaveCount(4)
        ->and(residentAcademicOffered())->toBe($expected);
});

it('does not offer a college, another program, another role, or a unit with no role', function (string $id): void {
    expect(residentAcademicOffered())->not->toContain($id);
})->with(['college', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'brand', 'institute', 'program', 'department_clinical', 'service_line', 'no-role']);

it('is registered under its own handle', function (): void {
    expect(Scope::find('resident_academic_unit'))->toBeInstanceOf(ResidentAcademicUnit::class);
});
