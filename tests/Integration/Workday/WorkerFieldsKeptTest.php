<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;

/**
 * The worker subtype, the employee subtype and the Workday IDs outlive a person
 * leaving UAMS (UAMS-Web/aether-people#334).
 *
 * The `person` blueprint shows the three only while `uams_worker_query` is on.
 * The Control Panel form leaves a field hidden by a condition out of the save,
 * and the save then stores nothing for it, unless the field sets `always_save`;
 * so each of the three sets it, and the form sends its value with the worker
 * question off as well as on. Sent with the question off, the values are no
 * longer something an editor can see, so their rules are skipped then
 * (`exclude_unless:uams_worker_query,true`), exactly as they were skipped while
 * the form left them out: a save never fails on a field the editor cannot see.
 * The employee subtype is shown only for an employee, so its rule is skipped
 * for anyone else in the same way. With the question on, the rules apply as
 * before.
 *
 * The validation runs the shipped blueprint's own worker fields, with their
 * rules and conditions as shipped, through Statamic's field validator, as the
 * Control Panel's entry update does. The rest of the blueprint is left out: it
 * needs fieldtypes only the host registers.
 *
 * @command  vendor/bin/pest tests/Integration/Workday/WorkerFieldsKeptTest.php
 */
beforeEach(function (): void {
    // Keep the saved people collection out of the tracked fixtures directory
    $directory = storage_path('framework/testing/worker-fields-kept/'.uniqid('', true));
    File::ensureDirectoryExists($directory);
    $this->workerFieldsDirectory = $directory;
    isolateStacheIn($directory.'/stache');

    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');

    // The worker question is a `true_false` field from aether-fieldtypes, whose provider the test app does not boot
    TrueFalse::register();

    // `unique_identifier` is the host's rule; a stand-in that accepts every ID keeps uniqueness out of these cases
    Validator::extend('unique_identifier', static fn (): bool => true);

    Collection::make('people')->save();
});

afterEach(function (): void {
    File::deleteDirectory((string) $this->workerFieldsDirectory);
});

/**
 * The shipped `person` blueprint, as the people collection serves it.
 */
function workerFieldsBlueprint(): StatamicBlueprint
{
    $blueprint = Collection::findByHandle('people')?->entryBlueprint('person');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The people collection served no person blueprint.');
    }

    return $blueprint;
}

/**
 * The validation errors the shipped worker fields report for a submitted
 * entry, keyed by field path.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function workerFieldsErrors(array $values): array
{
    $shipped = workerFieldsBlueprint();
    $config = [];
    foreach (['uams_worker_query', 'uams_worker_subtype', 'uams_employee_subtype', 'uams_workday_id'] as $handle) {
        $field = $shipped->field($handle);
        if (! $field instanceof Field) {
            throw new LogicException("The person blueprint has no {$handle} field.");
        }

        $config[$handle] = $field->config();
    }

    $fields = mustBe(Fields::class, Blueprint::makeFromFields($config)->fields()->addValues($values), 'the worker fields');
    $validator = mustBe(FieldsValidator::class, $fields->validator(), 'the worker fields validator')
        ->withReplacements(['id' => 'person-under-test', 'collection' => 'people', 'site' => 'default']);

    try {
        mustBe(FieldsValidator::class, $validator, 'the worker fields validator')->validate();
    } catch (ValidationException $validationException) {
        return mustBeStringKeyed($validationException->errors(), 'the validation errors');
    }

    return [];
}

/**
 * The errors reported on the worker fields alone, so a rule elsewhere in the
 * blueprint cannot decide a case here.
 *
 * @param  array<string, mixed>  $values
 * @return list<string>
 */
function workerFieldsFailing(array $values): array
{
    $failing = array_values(array_filter(
        array_keys(workerFieldsErrors($values)),
        static fn (string $key): bool => str_starts_with($key, 'uams_worker_subtype')
            || str_starts_with($key, 'uams_employee_subtype')
            || str_starts_with($key, 'uams_workday_id'),
    ));
    sort($failing);

    return $failing;
}

it('saves each worker field while it is hidden', function (string $handle): void {
    $field = workerFieldsBlueprint()->field($handle);
    if (! $field instanceof Field) {
        throw new LogicException("The person blueprint has no {$handle} field.");
    }

    expect($field->alwaysSave())->toBeTrue()
        ->and($field->conditions())->toHaveKey('if.uams_worker_query', 'equals true');
})->with(['uams_worker_subtype', 'uams_employee_subtype', 'uams_workday_id']);

it('accepts the kept worker fields of a person who is no longer a worker', function (): void {
    // An employee with no employee ID would be refused with the question on; with it off nothing is required
    expect(workerFieldsFailing([
        'uams_worker_query' => false,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => null,
        'uams_workday_id' => ['workday_universal_id' => 'WD-100'],
    ]))->toBe([])
        ->and(workerFieldsFailing([
            'uams_worker_query' => false,
            'uams_worker_subtype' => null,
            'uams_employee_subtype' => null,
            'uams_workday_id' => null,
        ]))->toBe([])
        ->and(workerFieldsFailing([
            'uams_worker_query' => false,
            'uams_worker_subtype' => 'contingent_worker',
            'uams_employee_subtype' => 'regular',
            'uams_workday_id' => ['workday_employee_id' => 'E-100'],
        ]))->toBe([]);
});

it('still requires the worker fields of a current worker', function (array $values, array $failing): void {
    expect(workerFieldsFailing(['uams_worker_query' => true, ...mustBeStringKeyed($values, 'the submitted values')]))->toBe($failing);
})->with([
    'no subtype' => [
        ['uams_worker_subtype' => null, 'uams_employee_subtype' => null, 'uams_workday_id' => null],
        ['uams_worker_subtype'],
    ],
    'an employee with no employee subtype or employee ID' => [
        ['uams_worker_subtype' => 'employee', 'uams_employee_subtype' => null, 'uams_workday_id' => ['workday_universal_id' => 'WD-100']],
        ['uams_employee_subtype', 'uams_workday_id.workday_employee_id'],
    ],
    'a contingent worker with no contingent worker ID' => [
        ['uams_worker_subtype' => 'contingent_worker', 'uams_employee_subtype' => null, 'uams_workday_id' => ['workday_universal_id' => 'WD-100']],
        ['uams_workday_id.workday_contingent_worker_id'],
    ],
    'a complete employee' => [
        ['uams_worker_subtype' => 'employee', 'uams_employee_subtype' => 'regular', 'uams_workday_id' => ['workday_employee_id' => 'E-100']],
        [],
    ],
]);

it('checks the kept Workday IDs for uniqueness only while the person is a worker', function (bool $worker, array $failing): void {
    // A stand-in for the host's rule that finds every ID already taken
    Validator::extend('unique_identifier', static fn (): bool => false);

    expect(workerFieldsFailing([
        'uams_worker_query' => $worker,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'uams_workday_id' => [
            'workday_universal_id' => 'WD-100',
            'workday_employee_id' => 'E-100',
            'workday_contingent_worker_id' => 'C-100',
            'workday_student_id' => 'S-100',
        ],
    ]))->toBe($failing);
})->with([
    'a current worker' => [true, [
        'uams_workday_id.workday_contingent_worker_id',
        'uams_workday_id.workday_employee_id',
        'uams_workday_id.workday_student_id',
        'uams_workday_id.workday_universal_id',
    ]],
    'no longer a worker' => [false, []],
]);
