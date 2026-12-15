<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;

/**
 * The `clinical_profile_disable_query` switch records a provider's request for no clinical
 * provider profile (UAMS-Web/aether-people#341, decided on UAMS-Web/aether-clinical#187).
 *
 * Only the label and instructions say so; the handle, the type, the default, the conditions and
 * the rules are the ones already stored values and `UAMS-Web/aether-clinical` depend on.
 *
 * @command  vendor/bin/pest tests/Integration/NoProfileRequestFieldTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');
});

/**
 * The shipped no-profile request field of the `person` blueprint.
 */
function noProfileRequestField(): Field
{
    $blueprint = mustBe(StatamicBlueprint::class, Collection::make('people')->entryBlueprint('person'), 'the person blueprint');

    return mustBe(Field::class, $blueprint->field('clinical_profile_disable_query'), 'the no-profile request field');
}

it("labels the switch as the provider's request for no profile", function (): void {
    $field = noProfileRequestField();

    expect($field->display())->toBe('Did the provider ask not to have a clinical provider profile?')
        ->and($field->get('instructions'))
        ->toBe('Turn this on only when the provider asked not to have a clinical provider profile. A provider with this on does not get one.');
});

it('keeps the handle, the type, the default, the conditions and the rules', function (): void {
    $field = noProfileRequestField();

    expect($field->handle())->toBe('clinical_profile_disable_query')
        ->and($field->type())->toBe('true_false')
        ->and($field->defaultValue())->toBeFalse()
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->conditions())->toBe(['if' => ['clinical_role_query' => 'equals true', 'direct_patient_care_query' => 'equals true']])
        ->and($field->get('validate'))->toBe(['required_unless:clinical_separated_query,true', 'sometimes']);
});
