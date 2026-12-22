<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Collection;
use Statamic\Facades\YAML;
use UAMSWeb\Aether\People\Rules\ResidentAcademicUnitRule;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;
use UAMSWeb\Aether\People\Support\ResidentAcademicUnitRoles;

covers(ResidentAcademicUnitRule::class, ResidentAcademicUnitRoles::class);

/**
 * A resident's academic department must have one of the four offered roles (UAMS-Web/aether-people#417).
 *
 * @command  vendor/bin/pest tests/Integration/Rules/ResidentAcademicUnitRuleTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('resident-academic-unit-rule');
    Collection::make('organizations')->save();

    foreach ([...ResidentAcademicUnitRoles::OFFERED_ROLES, 'college', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'brand', 'institute', 'program', 'department_clinical', 'service_line'] as $role) {
        roleTitleScopeUnitEntry($role, 'organizations', ['organization_role' => $role]);
    }

    roleTitleScopeUnitEntry('no-role', 'organizations');
});

/**
 * The messages the rule reports for a posted value, through the rule name the blueprint uses.
 *
 * @return list<string>
 */
function residentAcademicUnitMessages(mixed $value): array
{
    /** @var list<string> $messages */
    $messages = Validator::make(['resident_academic_department' => $value], ['resident_academic_department' => ['resident_academic_unit']])->errors()->get('resident_academic_department');

    return $messages;
}

/**
 * The message for a refused unit, naming the four offered roles.
 */
function residentAcademicUnitMessage(): string
{
    return __('aether-people::validation.resident_academic_unit', ['roles' => 'Department, Academic, Division, Academic, Program, Academic, Residency, Campus']);
}

it('accepts each of the four offered roles', function (string $role): void {
    expect(residentAcademicUnitMessages($role))->toBe([])
        ->and(residentAcademicUnitMessages([$role]))->toBe([]);
})->with(['department_academic', 'division_academic', 'program_academic_residency', 'campus']);

it('refuses every other role, a college included, naming the offered roles', function (string $role): void {
    expect(residentAcademicUnitMessages($role))->toBe([residentAcademicUnitMessage()])
        ->and(residentAcademicUnitMessages([$role]))->toBe([residentAcademicUnitMessage()]);
})->with(['college', 'program_academic', 'program_academic_degree', 'program_academic_fellowship', 'brand', 'institute', 'program', 'department_clinical', 'service_line', 'no-role']);

it('does not refuse an empty value or a link to no entry', function (mixed $value): void {
    expect(residentAcademicUnitMessages($value))->toBe([]);
})->with([
    'null' => [null],
    'an empty list' => [[]],
    'blank text' => ['  '],
    'an id that is no entry' => ['missing'],
]);

it('lists the roles by their labels, in list order', function (): void {
    expect(ResidentAcademicUnitRoles::labels())->toBe('Department, Academic, Division, Academic, Program, Academic, Residency, Campus')
        ->and(array_diff(ResidentAcademicUnitRoles::OFFERED_ROLES, array_keys(AcademicLeadershipUnitRoles::ROLE_LABELS)))->toBe([]);
});

it('is named by the resident department field only, and the fellow department keeps its scopes', function (): void {
    $fields = [];
    $collect = static function (mixed $node) use (&$collect, &$fields): void {
        if (! is_array($node)) {
            return;
        }

        if (isset($node['handle'], $node['field']) && is_string($node['handle'])) {
            $fields[$node['handle']] = $node['field'];
        }

        foreach ($node as $child) {
            $collect($child);
        }
    };
    $collect(YAML::file(__DIR__.'/../../../resources/collection-blueprints/people/person.yaml')->parse());

    $resident = mustBeStringKeyed($fields['resident_academic_department'] ?? null, 'the resident department field');
    $fellow = mustBeStringKeyed($fields['fellow_academic_department'] ?? null, 'the fellow department field');

    expect($resident['query_scopes'] ?? null)->toBe(['resident_academic_unit'])
        ->and($resident['validate'] ?? null)->toBe(['resident_academic_unit'])
        ->and($fellow['query_scopes'] ?? null)->toBe(['entries_by_organization_role_department_academic', 'entries_by_organization_role_division_academic'])
        ->and($fellow)->not->toHaveKey('validate');
});
