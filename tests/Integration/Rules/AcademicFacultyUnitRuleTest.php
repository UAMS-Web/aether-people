<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\YAML;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\People\Rules\AcademicFacultyUnitRule;
use UAMSWeb\Aether\People\Support\AcademicFacultyUnitRoles;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;
use UAMSWeb\Aether\People\Support\RoleTitleDefinition;

covers(AcademicFacultyUnitRule::class, AcademicFacultyUnitRoles::class);

/**
 * A faculty role row's linked unit must have one of the offered roles (UAMS-Web/aether-people#416).
 *
 * @command  vendor/bin/pest tests/Integration/Rules/AcademicFacultyUnitRuleTest.php
 */
beforeEach(function (): void {
    RoleTitleDefinition::forgetInstance();
    isolateStacheAndBlueprintsIn('academic-faculty-unit-rule');
    Collection::make('organizations')->save();

    // One unit of every role the leadership row offers, one of each other role a unit can have, and one with no role
    foreach ([...AcademicLeadershipUnitRoles::OFFERED_ROLES, 'brand', 'institute', 'program', 'department_clinical', 'service_line'] as $role) {
        roleTitleScopeUnitEntry($role, 'organizations', ['organization_role' => $role]);
    }

    roleTitleScopeUnitEntry('no-role', 'organizations');
});

afterEach(function (): void {
    RoleTitleDefinition::forgetInstance();
});

/**
 * The messages the rule reports for a row, validated at the title's `object` as the fieldtype does.
 *
 * @param  array<string, mixed>  $title  Posted title
 * @return list<string>
 */
function academicFacultyUnitMessages(array $title, mixed $unit): array
{
    $data = ['rows' => [['title' => $title, 'department' => $unit]]];

    /** @var list<string> $messages */
    $messages = Validator::make($data, ['rows.0.title.object' => ['nullable', 'string', new AcademicFacultyUnitRule('rows.0.title', 'department')]])->errors()->get('rows.0.title.object');

    return $messages;
}

/**
 * The message for a refused row, naming every offered role.
 */
function academicFacultyUnitMessage(): string
{
    return __('aether-people::fieldtypes.role_title.validation.faculty_unit_role', ['roles' => 'College, Department, Academic, Division, Academic, Campus']);
}

it('accepts each of the four offered roles whatever the title object', function (string $role): void {
    foreach (['department', 'division', 'fellowship_program', null] as $object) {
        expect(academicFacultyUnitMessages(['configuration' => 'faculty', 'object' => $object], $role))->toBe([]);
    }
})->with(['college', 'department_academic', 'division_academic', 'campus']);

it('refuses every other role, a program unit included, naming the offered roles', function (string $role): void {
    expect(academicFacultyUnitMessages(['configuration' => 'faculty', 'object' => null], $role))->toBe([academicFacultyUnitMessage()]);
})->with(['program_academic', 'program_academic_degree', 'program_academic_fellowship', 'program_academic_residency', 'program', 'brand', 'institute', 'department_clinical', 'service_line', 'no-role']);

it('accepts the single-item list the picker posts', function (): void {
    expect(academicFacultyUnitMessages(['configuration' => 'faculty'], ['college']))->toBe([])
        ->and(academicFacultyUnitMessages(['configuration' => 'faculty'], ['program_academic']))->toBe([academicFacultyUnitMessage()]);
});

it('does not refuse a row with no linked unit or a link to no entry', function (mixed $unit): void {
    expect(academicFacultyUnitMessages(['configuration' => 'faculty'], $unit))->toBe([]);
})->with([
    'no value' => [null],
    'an empty list' => [[]],
    'blank text' => ['  '],
    'an id that is no entry' => ['missing'],
]);

it('runs for a title that posts no object at all', function (): void {
    $data = ['rows' => [['title' => ['configuration' => 'faculty'], 'department' => 'program_academic']]];

    $messages = Validator::make($data, ['rows.0.title.object' => ['nullable', 'string', new AcademicFacultyUnitRule('rows.0.title', 'department')]])->errors()->get('rows.0.title.object');

    expect($messages)->toBe([academicFacultyUnitMessage()]);
});

it('reads the row link beside a top-level title', function (): void {
    $rule = new AcademicFacultyUnitRule('title', 'department');
    $messages = static fn (string $unit): array => Validator::make(['title' => ['configuration' => 'faculty'], 'department' => $unit], ['title.object' => [$rule]])->errors()->get('title.object');

    expect($messages('campus'))->toBe([])
        ->and($messages('program_academic'))->toBe([academicFacultyUnitMessage()]);
});

it('lists the roles by their labels, in list order', function (): void {
    expect(AcademicFacultyUnitRoles::labels())->toBe('College, Department, Academic, Division, Academic, Campus');
});

/**
 * The shipped `job_title` replicator's validation of one faculty row.
 *
 * @return list<string> Attributes that fail, sorted
 */
function academicFacultyRowFailures(string $unit): array
{
    $entries = mustBeArray(YAML::file(__DIR__.'/../../../resources/fieldsets/uamsweb_common_people.yaml')->parse()['fields'] ?? null, 'the people fieldset fields');
    $jobTitle = null;
    foreach ($entries as $entry) {
        $entry = mustBeStringKeyed($entry, 'a people fieldset field');
        if (($entry['handle'] ?? null) === 'job_title') {
            $jobTitle = mustBeStringKeyed($entry['field'] ?? null, 'the job_title field');
        }
    }

    $fields = mustBe(Fields::class, Blueprint::makeFromFields(['job_title' => $jobTitle])->fields()->addValues([
        'job_title' => [[
            'type' => 'faculty_role_title',
            'title' => ['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor', 'object' => null],
            'department' => [$unit],
        ]],
    ]), 'the job_title field');

    $failing = [];
    try {
        mustBe(FieldsValidator::class, $fields->validator(), 'the job_title validator')->validate();
    } catch (ValidationException $validationException) {
        foreach (array_keys(mustBeStringKeyed($validationException->errors(), 'the validation errors')) as $key) {
            $failing[] = (string) $key;
        }
    }

    sort($failing);

    return $failing;
}

it('refuses a program unit and accepts a college or a campus through the shipped job_title replicator', function (): void {
    expect(academicFacultyRowFailures('program_academic'))->toBe(['job_title.0.title.object'])
        ->and(academicFacultyRowFailures('program_academic_degree'))->toBe(['job_title.0.title.object'])
        ->and(academicFacultyRowFailures('college'))->toBe([])
        ->and(academicFacultyRowFailures('campus'))->toBe([])
        ->and(academicFacultyRowFailures('department_academic'))->toBe([])
        ->and(academicFacultyRowFailures('division_academic'))->toBe([]);
});
