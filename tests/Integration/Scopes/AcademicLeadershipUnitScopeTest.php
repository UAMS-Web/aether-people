<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Scope;
use Statamic\Facades\YAML;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\People\Scopes\AcademicLeadershipUnit;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;

covers(AcademicLeadershipUnit::class, AcademicLeadershipUnitRoles::class);

/**
 * The academic leadership row's `department` input offers exactly the eight
 * roles Josh chose (UAMS-Web/aether-people#415).
 *
 * @command  vendor/bin/pest tests/Integration/Scopes/AcademicLeadershipUnitScopeTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('academic-leadership-unit-scope');
    Collection::make('organizations')->save();

    // One unit of every offered role, and units of roles the input must not offer
    foreach ([...AcademicLeadershipUnitRoles::OFFERED_ROLES, 'brand', 'institute', 'program', 'department_clinical', 'department_institutional', 'service_line'] as $role) {
        roleTitleScopeUnitEntry($role, 'organizations', ['organization_role' => $role]);
    }

    roleTitleScopeUnitEntry('no-role', 'organizations');
});

/**
 * The unit ids the scope offers, in a stable order.
 *
 * @return list<string>
 */
function academicLeadershipOffered(): array
{
    $query = mustBe(EntryQueryBuilder::class, Entry::query(), 'the entry query');
    $query->where('collection', 'organizations');
    (new AcademicLeadershipUnit)->apply($query, ['queryScopes' => ['academic_leadership_unit']]);

    $ids = [];
    foreach (mustBe(Illuminate\Support\Collection::class, $query->get(), 'the offered entries') as $entry) {
        $id = mustBe(Statamic\Entries\Entry::class, $entry, 'an offered entry')->id();
        $ids[] = \is_string($id) ? $id : '';
    }

    sort($ids);

    return $ids;
}

it('offers exactly the eight roles, a college and a campus included', function (): void {
    $expected = AcademicLeadershipUnitRoles::OFFERED_ROLES;
    sort($expected);

    expect(AcademicLeadershipUnitRoles::OFFERED_ROLES)->toHaveCount(8)
        ->and(academicLeadershipOffered())->toBe($expected);
});

it('offers a college and a campus', function (string $role): void {
    expect(academicLeadershipOffered())->toContain($role);
})->with(['college', 'campus']);

it('does not offer a role outside the eight, or a unit with no role', function (string $id): void {
    expect(academicLeadershipOffered())->not->toContain($id);
})->with(['brand', 'institute', 'program', 'department_clinical', 'department_institutional', 'service_line', 'no-role']);

it('is the scope the leadership row names, and the faculty row keeps the shared one', function (): void {
    $fields = mustBeArray(YAML::file(\dirname(__DIR__, 3).'/resources/fieldsets/uamsweb_common_people.yaml')->parse()['fields'] ?? null, 'the people fieldset fields');
    $scopesOf = static function (string $set) use ($fields): mixed {
        foreach ($fields as $field) {
            $field = mustBeStringKeyed($field, 'a people fieldset field');
            if (($field['handle'] ?? null) !== 'job_title') {
                continue;
            }

            $sets = mustBeStringKeyed(mustBeStringKeyed(mustBeStringKeyed(mustBeStringKeyed($field['field'] ?? null, 'job_title')['sets'] ?? null, 'sets')['academic_roles'] ?? null, 'academic_roles')['sets'] ?? null, 'academic sets');

            foreach (mustBeArray(mustBeStringKeyed($sets[$set] ?? null, $set)['fields'] ?? null, 'set fields') as $setField) {
                $setField = mustBeStringKeyed($setField, 'a set field');
                if (($setField['handle'] ?? null) === 'department') {
                    return mustBeStringKeyed($setField['field'] ?? null, 'department')['query_scopes'] ?? null;
                }
            }
        }

        return null;
    };

    expect($scopesOf('academic_leadership_role'))->toBe(['academic_leadership_unit'])
        ->and($scopesOf('faculty_role_title'))->toBe(['entries_by_organization_role_academic_unit'])
        ->and(Scope::find('academic_leadership_unit'))->toBeInstanceOf(AcademicLeadershipUnit::class);
});
