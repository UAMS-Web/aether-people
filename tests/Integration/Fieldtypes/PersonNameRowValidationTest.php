<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;

covers(PersonName::class);

/**
 * A `person_name` in a replicator row is checked against its own switches, not those of the top-level
 * field that shares its handle, as an alternate name shares the legal name's (UAMS-Web/aether-people#498).
 *
 * @command vendor/bin/pest tests/Integration/Fieldtypes/PersonNameRowValidationTest.php
 */

// The host registers these two rules; here they accept every text, since only the switches are tested
beforeEach(function (): void {
    foreach (['name', 'international_phonetic_alphabet'] as $rule) {
        Validator::extend($rule, static fn (): bool => true);
    }
});

/**
 * A complete name, with the given parts replaced.
 *
 * @param  array<string, mixed>  $parts
 * @return array<string, mixed>
 */
function rowName(array $parts = []): array
{
    return [
        'first_name' => ['text' => 'Leonard', 'phonetic_text' => ''],
        'no_middle_name' => false,
        'middle_name' => ['text' => 'Horatio', 'phonetic_text' => ''],
        'last_name' => ['text' => 'McCoy', 'phonetic_text' => ''],
        'no_generational_suffix' => false,
        'generational_suffix' => 'Jr.',
        ...$parts,
    ];
}

/**
 * The keys that fail when a legal name and one alternate name are saved together.
 *
 * @param  array<string, mixed>  $legal
 * @param  array<string, mixed>  $alternate
 * @return list<string>
 */
function rowNameErrors(array $legal, array $alternate): array
{
    $name = ['type' => 'person_name', 'include_nickname' => false, 'include_display_format' => false, 'validate' => ['required']];
    $blueprint = Blueprint::makeFromFields([
        'person_name' => $name,
        'alternate_name' => ['type' => 'replicator', 'sets' => ['names' => ['sets' => ['alternate' => [
            'fields' => [['handle' => 'person_name', 'field' => $name]],
        ]]]]],
    ]);

    $fields = mustBe(Fields::class, $blueprint->fields()->addValues([
        'person_name' => $legal,
        'alternate_name' => [['_id' => 'one', 'type' => 'alternate', 'enabled' => true, 'person_name' => $alternate]],
    ]), 'the filled fields');
    $fieldsValidator = mustBe(FieldsValidator::class, $fields->validator(), 'the validator of the fields');
    $validator = mustBe(ValidatorContract::class, $fieldsValidator->validator(), 'the validator');

    return array_map(strval(...), array_keys($validator->errors()->toArray()));
}

it('accepts a row that hides a part the legal name has', function (): void {
    $alternate = rowName([
        'no_middle_name' => true,
        'middle_name' => ['text' => null, 'phonetic_text' => null],
        'no_generational_suffix' => true,
        'generational_suffix' => null,
    ]);

    expect(rowNameErrors(rowName(), $alternate))->toBe([]);
});

it('refuses a row that leaves a shown part empty when the legal name hides that part', function (): void {
    $legal = rowName([
        'no_middle_name' => true,
        'middle_name' => ['text' => null, 'phonetic_text' => null],
        'no_generational_suffix' => true,
        'generational_suffix' => null,
    ]);
    $alternate = rowName(['middle_name' => ['text' => '', 'phonetic_text' => ''], 'generational_suffix' => null]);

    expect(rowNameErrors($legal, $alternate))->toEqualCanonicalizing([
        'alternate_name.0.person_name.middle_name.text',
        'alternate_name.0.person_name.generational_suffix',
    ]);
});

it('still checks the top-level name against its own switches', function (): void {
    $legal = rowName(['middle_name' => ['text' => '', 'phonetic_text' => ''], 'generational_suffix' => null]);

    expect(rowNameErrors($legal, rowName()))->toEqualCanonicalizing([
        'person_name.middle_name.text',
        'person_name.generational_suffix',
    ]);
});
