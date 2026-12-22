<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Scope;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Scopes\AcademicFacultyUnit;
use UAMSWeb\Aether\People\Support\AcademicFacultyUnitRoles;

covers(AcademicFacultyUnit::class);

/**
 * The faculty row's `department` input offers exactly the four roles Josh chose (UAMS-Web/aether-people#416).
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/AcademicFacultyUnitScopeTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('academic-faculty-unit-scope');
    Collection::make('organizations')->save();

    foreach ([...AcademicFacultyUnitRoles::OFFERED_ROLES, 'brand', 'institute', 'program', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'program_academic_residency', 'department_clinical', 'service_line'] as $role) {
        roleTitleScopeUnitEntry($role, 'organizations', ['organization_role' => $role]);
    }

    roleTitleScopeUnitEntry('no-role', 'organizations');
});

/**
 * The unit ids the scope offers, in a stable order.
 *
 * @return list<string>
 */
function academicFacultyOffered(): array
{
    $query = mustBe(EntryQueryBuilder::class, Entry::query(), 'the entry query');
    $query->where('collection', 'organizations');
    (new AcademicFacultyUnit)->apply($query, ['queryScopes' => ['academic_faculty_unit']]);

    $ids = [];
    foreach (mustBe(IlluminateCollection::class, $query->get(), 'the offered entries') as $entry) {
        $id = mustBe(StatamicEntry::class, $entry, 'an offered entry')->id();
        $ids[] = \is_string($id) ? $id : '';
    }

    sort($ids);

    return $ids;
}

it('offers exactly the four roles, a college and a campus included', function (): void {
    $expected = AcademicFacultyUnitRoles::OFFERED_ROLES;
    sort($expected);

    expect(AcademicFacultyUnitRoles::OFFERED_ROLES)->toHaveCount(4)
        ->and(academicFacultyOffered())->toBe($expected);
});

it('does not offer a program, another role, or a unit with no role', function (string $id): void {
    expect(academicFacultyOffered())->not->toContain($id);
})->with(['program', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'program_academic_residency', 'brand', 'institute', 'department_clinical', 'service_line', 'no-role']);

it('is registered under its own handle', function (): void {
    expect(Scope::find('academic_faculty_unit'))->toBeInstanceOf(AcademicFacultyUnit::class);
});
