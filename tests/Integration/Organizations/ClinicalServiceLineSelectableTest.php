<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;
use Statamic\Facades\Blueprint as BlueprintFacade;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;

/**
 * The yes/no field that lets an organization be picked as a clinical service
 * line although its role is not Service Line (UAMS-Web/aether-people#387).
 *
 * @command  vendor/bin/pest tests/Integration/Organizations/ClinicalServiceLineSelectableTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');
});

/**
 * A field of one of the organization blueprints, as the collection serves it.
 */
function organizationField(string $blueprint, string $handle): Field
{
    Collection::make('organizations')->save();

    $found = Collection::findByHandle('organizations')?->entryBlueprint($blueprint);
    Assert::assertInstanceOf(Blueprint::class, $found);

    $field = $found->field($handle);
    Assert::assertInstanceOf(Field::class, $field);

    return $field;
}

it('offers the flag as the shared Yes/No input, No by default', function (): void {
    $field = organizationField('organization', 'clinical_service_line_selectable_query');

    // The fieldtype comes from aether-fieldtypes, whose provider the test app does not boot
    expect($field->type())->toBe('true_false')
        ->and($field->config()['label_true'] ?? null)->toBe('Yes')
        ->and($field->config()['default'] ?? null)->toBeFalse()
        ->and($field->config()['validate'] ?? null)->toBe(['required', 'sometimes']);
});

it('accepts both Yes and No and refuses an unanswered flag', function (mixed $answer, bool $passes): void {
    // The Yes/No input is a `true_false` field from aether-fieldtypes, whose provider the test app does not boot
    TrueFalse::register();

    $config = organizationField('organization', 'clinical_service_line_selectable_query')->config();
    $fields = mustBe(Fields::class, BlueprintFacade::makeFromFields(['clinical_service_line_selectable_query' => $config])->fields()->addValues(['clinical_service_line_selectable_query' => $answer]), 'the flag field');

    $failed = false;
    try {
        mustBe(FieldsValidator::class, $fields->validator(), 'the flag validator')->validate();
    } catch (ValidationException) {
        $failed = true;
    }

    expect($failed)->toBe(! $passes);
})->with([
    'yes' => [true, true],
    'no' => [false, true],
    'unset' => [null, false],
]);

it('shows the flag for every chosen role except service line', function (): void {
    $conditions = organizationField('organization', 'clinical_service_line_selectable_query')->config()['if'] ?? null;
    Assert::assertIsArray($conditions);
    $condition = $conditions['organization_role'] ?? null;
    Assert::assertIsString($condition);
    Assert::assertStringStartsWith('contains_any ', $condition);

    $options = organizationField('organization', 'organization_role')->config()['options'] ?? null;
    Assert::assertIsArray($options);
    $roles = array_map(strval(...), array_keys($options));

    $listed = array_map(trim(...), explode(',', substr($condition, strlen('contains_any '))));

    // The Control Panel shows the field when the chosen role contains any listed
    // word, so an empty role matches none. Apply that to every role.
    $shown = array_values(array_filter(
        ['', ...$roles],
        fn (string $role): bool => array_any($listed, fn (string $word): bool => str_contains($role, $word)),
    ));

    expect($shown)->toBe(array_values(array_diff($roles, ['service_line'])));
});

it('leaves the flag off the external organization blueprint', function (): void {
    Collection::make('organizations')->save();

    $blueprint = Collection::findByHandle('organizations')?->entryBlueprint('external_organization');
    Assert::assertInstanceOf(Blueprint::class, $blueprint);

    expect($blueprint->hasField('organization_role'))->toBeTrue()
        ->and($blueprint->hasField('clinical_service_line_selectable_query'))->toBeFalse();
});

it('offers the fellowship and residency program roles after the degree program', function (): void {
    $options = organizationField('organization', 'organization_role')->config()['options'] ?? null;
    Assert::assertIsArray($options);
    $roles = array_map(strval(...), array_keys($options));
    $position = array_search('program_academic_degree', $roles, true);

    expect(array_slice($roles, (int) $position + 1, 2))->toBe(['program_academic_fellowship', 'program_academic_residency'])
        ->and($options['program_academic_fellowship'])->toBe('Program, Academic, Fellowship')
        ->and($options['program_academic_residency'])->toBe('Program, Academic, Residency');
});

it('shows the flag for the fellowship and residency program roles, and not for service line', function (): void {
    $conditions = organizationField('organization', 'clinical_service_line_selectable_query')->config()['if'] ?? null;
    Assert::assertIsArray($conditions);
    $condition = $conditions['organization_role'] ?? null;
    Assert::assertIsString($condition);
    $listed = array_map(trim(...), explode(',', substr($condition, strlen('contains_any '))));

    expect($listed)->toContain('program_academic_fellowship', 'program_academic_residency')
        ->not->toContain('service_line');
});
