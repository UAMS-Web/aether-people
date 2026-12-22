<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\YAML;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\People\Rules\AcademicLeadershipUnitRule;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;
use UAMSWeb\Aether\People\Support\RoleTitleDefinition;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

covers(AcademicLeadershipUnitRule::class, AcademicLeadershipUnitRoles::class);

/**
 * An academic leadership row's linked unit must have the `organization_role`
 * its title's object takes (UAMS-Web/aether-people#399).
 *
 * @command  vendor/bin/pest tests/Integration/Rules/AcademicLeadershipUnitRuleTest.php
 */
beforeEach(function (): void {
    RoleTitleDefinition::forgetInstance();
    isolateStacheAndBlueprintsIn('academic-leadership-unit-rule');
    Collection::make('organizations')->save();

    // One unit of each role the table names, and one of a role it never names
    foreach ([...AcademicLeadershipUnitRoles::OFFERED_ROLES, 'brand', 'institute', 'program', 'department_clinical'] as $role) {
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
function academicLeadershipUnitMessages(array $title, mixed $unit): array
{
    $data = ['rows' => [['title' => $title, 'department' => $unit]]];

    /** @var list<string> $messages */
    $messages = Validator::make($data, ['rows.0.title.object' => ['nullable', 'string', new AcademicLeadershipUnitRule('rows.0.title', 'department')]])->errors()->get('rows.0.title.object');

    return $messages;
}

/**
 * A posted academic leadership title naming an object, or none.
 *
 * @return array<string, mixed>
 */
function academicLeadershipTitle(?string $object): array
{
    return ['configuration' => 'academic_leadership', 'object' => $object];
}

/**
 * The message for a refused row, naming the roles the object takes.
 *
 * @param  string  ...$roles  Allowed `organization_role` handles, in the order the rule lists them
 */
function academicLeadershipUnitMessage(string ...$roles): string
{
    return __('aether-people::fieldtypes.role_title.validation.unit_role_for_object', ['roles' => implode(', ', array_map(AcademicLeadershipUnitRoles::label(...), $roles))]);
}

/**
 * Roles a title that selects no unit may sit on, in the order the rule lists them.
 *
 * @return list<string>
 */
function academicLeadershipFallbackRoles(): array
{
    return ['department_academic', 'college', 'campus', 'program_academic', 'program_academic_degree'];
}

/**
 * Every object a title can name.
 *
 * @return array<string, array{string|null}>
 */
function academicLeadershipObjects(): array
{
    return [
        'department' => ['department'],
        'division' => ['division'],
        'section' => ['section'],
        'fellowship program' => ['fellowship_program'],
        'residency program' => ['residency_program'],
        'medical student clerkship' => ['medical_student_clerkship'],
        'training' => ['training'],
        'no object' => [null],
    ];
}

/**
 * The roles a title object's unit may have, written out here rather than read from the table under test.
 *
 * @return list<string>
 */
function academicLeadershipRolesFor(?string $object): array
{
    return match ($object) {
        'division', 'section' => ['division_academic'],
        'fellowship_program' => ['program_academic_fellowship'],
        'residency_program' => ['program_academic_residency'],
        default => academicLeadershipFallbackRoles(),
    };
}

it('accepts each unit role an object takes', function (?string $object): void {
    foreach (academicLeadershipRolesFor($object) as $role) {
        expect(academicLeadershipUnitMessages(academicLeadershipTitle($object), $role))->toBe([]);
    }
})->with(academicLeadershipObjects());

it('refuses every other unit for each object, naming the roles the object takes', function (?string $object): void {
    $roles = academicLeadershipRolesFor($object);
    $others = array_diff([...AcademicLeadershipUnitRoles::OFFERED_ROLES, 'brand', 'institute', 'program', 'department_clinical', 'no-role'], $roles);

    foreach ($others as $other) {
        expect(academicLeadershipUnitMessages(academicLeadershipTitle($object), $other))->toBe([academicLeadershipUnitMessage(...$roles)]);
    }
})->with(academicLeadershipObjects());

it('accepts a college and a campus only where no object selects the unit', function (string $role): void {
    foreach (['department', 'medical_student_clerkship', 'training', null] as $object) {
        expect(academicLeadershipUnitMessages(academicLeadershipTitle($object), $role))->toBe([]);
    }

    foreach (['division', 'section', 'fellowship_program', 'residency_program'] as $object) {
        expect(academicLeadershipUnitMessages(academicLeadershipTitle($object), $role))->not->toBe([]);
    }
})->with(['college', 'campus']);

it('reads the optional-none sentinel and a blank object as no object', function (string $object): void {
    // The sentinel is read from the role_title definition, which needs the booted app
    $object = $object === 'sentinel' ? RoleTitleValue::optionalSelectionNone() : $object;

    expect(academicLeadershipUnitMessages(academicLeadershipTitle($object), 'department_academic'))->toBe([])
        ->and(academicLeadershipUnitMessages(academicLeadershipTitle($object), 'division_academic'))->toBe([academicLeadershipUnitMessage(...academicLeadershipFallbackRoles())]);
})->with([
    'the sentinel' => ['sentinel'],
    'blank text' => ['   '],
]);

it('reads an object under another configuration as no object, as the composer does', function (): void {
    $title = ['configuration' => 'faculty', 'object' => 'division'];

    expect(academicLeadershipUnitMessages($title, 'department_academic'))->toBe([])
        ->and(academicLeadershipUnitMessages($title, 'division_academic'))->toBe([academicLeadershipUnitMessage(...academicLeadershipFallbackRoles())]);
});

it('accepts the single-item list the picker posts', function (): void {
    expect(academicLeadershipUnitMessages(academicLeadershipTitle('division'), ['division_academic']))->toBe([])
        ->and(academicLeadershipUnitMessages(academicLeadershipTitle('division'), ['department_academic']))->toBe([academicLeadershipUnitMessage('division_academic')]);
});

it('does not refuse a row with no linked unit or a link to no entry', function (mixed $unit): void {
    expect(academicLeadershipUnitMessages(academicLeadershipTitle('division'), $unit))->toBe([]);
})->with([
    'no value' => [null],
    'an empty list' => [[]],
    'blank text' => ['  '],
    'an id that is no entry' => ['missing'],
]);

it('runs for a title that posts no object at all', function (): void {
    $data = ['rows' => [['title' => ['configuration' => 'academic_leadership'], 'department' => 'division_academic']]];

    $messages = Validator::make($data, ['rows.0.title.object' => ['nullable', 'string', new AcademicLeadershipUnitRule('rows.0.title', 'department')]])->errors()->get('rows.0.title.object');

    expect($messages)->toBe([academicLeadershipUnitMessage(...academicLeadershipFallbackRoles())]);
});

it('keeps every role the table names in the label list and offers each of them', function (): void {
    $named = [...array_values(AcademicLeadershipUnitRoles::ROLE_BY_OBJECT), ...AcademicLeadershipUnitRoles::FALLBACK_ROLES];

    expect(array_diff($named, array_keys(AcademicLeadershipUnitRoles::ROLE_LABELS)))->toBe([])
        ->and(array_diff($named, AcademicLeadershipUnitRoles::OFFERED_ROLES))->toBe([])
        ->and(array_diff(AcademicLeadershipUnitRoles::OFFERED_ROLES, $named))->toBe([])
        ->and(AcademicLeadershipUnitRoles::rolesForObject('not_an_object'))->toBe(AcademicLeadershipUnitRoles::FALLBACK_ROLES)
        ->and(AcademicLeadershipUnitRoles::label('not_a_role'))->toBe('not_a_role');
});

/**
 * The shipped `job_title` replicator's validation of one academic leadership row.
 *
 * @param  string|null  $object  Object the title names, or null
 * @return list<string> Attributes that fail, sorted
 */
function academicLeadershipRowFailures(?string $object, string $unit): array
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
            'type' => 'academic_leadership_role',
            'title' => [
                'mode' => 'structured',
                'configuration' => 'academic_leadership',
                'object' => $object,
            ],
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

it('refuses a mismatched unit and accepts a matching one through the shipped job_title replicator', function (): void {
    expect(academicLeadershipRowFailures('division', 'department_academic'))->toBe(['job_title.0.title.object'])
        ->and(academicLeadershipRowFailures('division', 'college'))->toBe(['job_title.0.title.object'])
        ->and(academicLeadershipRowFailures('division', 'division_academic'))->toBe([])
        ->and(academicLeadershipRowFailures(null, 'division_academic'))->toBe(['job_title.0.title.object'])
        ->and(academicLeadershipRowFailures(null, 'department_academic'))->toBe([])
        ->and(academicLeadershipRowFailures(null, 'college'))->toBe([])
        ->and(academicLeadershipRowFailures('training', 'campus'))->toBe([]);
});

it('labels each role as the organization_role select does', function (): void {
    expect(AcademicLeadershipUnitRoles::label('department_academic'))->toBe('Department, Academic')
        ->and(AcademicLeadershipUnitRoles::label('division_academic'))->toBe('Division, Academic')
        ->and(AcademicLeadershipUnitRoles::label('college'))->toBe('College')
        ->and(AcademicLeadershipUnitRoles::label('campus'))->toBe('Campus')
        ->and(AcademicLeadershipUnitRoles::label('program_academic'))->toBe('Program, Academic')
        ->and(AcademicLeadershipUnitRoles::label('program_academic_degree'))->toBe('Program, Academic, Degree')
        ->and(AcademicLeadershipUnitRoles::label('program_academic_fellowship'))->toBe('Program, Academic, Fellowship')
        ->and(AcademicLeadershipUnitRoles::label('program_academic_residency'))->toBe('Program, Academic, Residency');
});

it('reads a padded object as the object it names', function (): void {
    expect(academicLeadershipUnitMessages(academicLeadershipTitle('  division '), 'division_academic'))->toBe([])
        ->and(academicLeadershipUnitMessages(academicLeadershipTitle('  division '), 'department_academic'))->toBe([academicLeadershipUnitMessage('division_academic')]);
});

it('reads the row link beside a top-level title', function (): void {
    $rule = new AcademicLeadershipUnitRule('title', 'department');
    $messages = static fn (string $unit): array => Validator::make(['title' => academicLeadershipTitle('division'), 'department' => $unit], ['title.object' => [$rule]])->errors()->get('title.object');

    expect($messages('division_academic'))->toBe([])
        ->and($messages('department_academic'))->toBe([academicLeadershipUnitMessage('division_academic')]);
});
