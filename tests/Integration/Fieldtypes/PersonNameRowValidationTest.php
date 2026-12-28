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

/**
 * The keys that fail when a name in a group, and one in a row, are saved beside a top-level name.
 *
 * @param  array<string, mixed>  $legal  The top-level name.
 * @param  array<string, mixed>  $inGroup  The name in the group.
 * @param  array<string, mixed>  $inRow  The name in a row of a replicator that holds a group.
 * @param  array<string, mixed>  $config  The settings of every `person_name` field.
 * @return list<string>
 */
function nestedNameErrors(array $legal, array $inGroup, array $inRow, array $config): array
{
    $name = ['type' => 'person_name', 'include_nickname' => false, ...$config];
    $blueprint = Blueprint::makeFromFields([
        'person_name' => $name,
        'details' => ['type' => 'group', 'fields' => [['handle' => 'person_name', 'field' => $name]]],
        'alternate_name' => ['type' => 'replicator', 'sets' => ['names' => ['sets' => ['alternate' => [
            'fields' => [['handle' => 'person_name', 'field' => $name]],
        ]]]]],
    ]);

    $fields = mustBe(Fields::class, $blueprint->fields()->addValues([
        'person_name' => $legal,
        'details' => ['person_name' => $inGroup],
        'alternate_name' => [['_id' => 'one', 'type' => 'alternate', 'enabled' => true, 'person_name' => $inRow]],
    ]), 'the filled fields');
    $fieldsValidator = mustBe(FieldsValidator::class, $fields->validator(), 'the validator of the fields');
    $validator = mustBe(ValidatorContract::class, $fieldsValidator->validator(), 'the validator');

    return array_map(strval(...), array_keys($validator->errors()->toArray()));
}

it('checks a name in a group against its own switches (UAMS-Web/aether-people#514)', function (): void {
    $hidden = rowName([
        'no_middle_name' => true,
        'middle_name' => ['text' => null, 'phonetic_text' => null],
        'generational_suffix' => 'Jr.',
    ]);
    $config = ['include_display_format' => false, 'validate' => ['required']];

    // The group hides the middle name and the top-level name shows it: the group's own switch applies
    expect(nestedNameErrors(rowName(), $hidden, rowName(), $config))->toBe([])
        // The group shows it and leaves it empty while the top-level name hides it: the group is refused
        ->and(nestedNameErrors($hidden, rowName(['middle_name' => ['text' => '', 'phonetic_text' => '']]), $hidden, $config))
        ->toBe(['details.person_name.middle_name.text']);
});

it('checks the format chosen for a name in a row by the name in that row (UAMS-Web/aether-people#514)', function (): void {
    $config = ['include_display_format' => true];
    $empty = ['first_name' => ['text' => null, 'phonetic_text' => null]];

    // The top-level name allows no format. Only the row's own name can refuse one.
    expect(nestedNameErrors($empty, $empty, rowName(['no_nickname' => true, 'display_format' => 'not_a_format@ns']), $config))
        ->toBe(['alternate_name.0.person_name.display_format'])
        ->and(nestedNameErrors($empty, $empty, rowName(['no_nickname' => true, 'display_format' => 'full_first_only@ns']), $config))->toBe([]);
});

it('checks a name in groups inside a row by the name in those groups (UAMS-Web/aether-people#514)', function (): void {
    $name = ['type' => 'person_name', 'include_nickname' => false, 'include_display_format' => false, 'validate' => ['required']];
    $inner = ['type' => 'group', 'fields' => [['handle' => 'person_name', 'field' => $name]]];
    $outer = ['type' => 'group', 'fields' => [['handle' => 'inner', 'field' => $inner]]];
    $set = ['fields' => [['handle' => 'outer', 'field' => $outer]]];
    $blueprint = Blueprint::makeFromFields([
        'alternate_name' => ['type' => 'replicator', 'sets' => ['names' => ['sets' => ['alternate' => $set]]]],
    ]);

    $fields = mustBe(Fields::class, $blueprint->fields()->addValues([
        'alternate_name' => [[
            '_id' => 'one', 'type' => 'alternate', 'enabled' => true,
            'outer' => ['inner' => ['person_name' => rowName(['middle_name' => ['text' => '', 'phonetic_text' => '']])]],
        ]],
    ]), 'the filled fields');
    $fieldsValidator = mustBe(FieldsValidator::class, $fields->validator(), 'the validator of the fields');
    $validator = mustBe(ValidatorContract::class, $fieldsValidator->validator(), 'the validator');

    expect(array_map(strval(...), array_keys($validator->errors()->toArray())))
        ->toBe(['alternate_name.0.outer.inner.person_name.middle_name.text']);
});

it('checks a name in a replicator inside a group by the name in that row (UAMS-Web/aether-people#523)', function (): void {
    $name = ['type' => 'person_name', 'include_nickname' => false, 'include_display_format' => false, 'validate' => ['required']];
    $replicator = ['type' => 'replicator', 'sets' => ['names' => ['sets' => ['alternate' => [
        'fields' => [['handle' => 'person_name', 'field' => $name]],
    ]]]]];
    $blueprint = Blueprint::makeFromFields([
        'outer' => ['type' => 'group', 'fields' => [['handle' => 'alternate_name', 'field' => $replicator]]],
    ]);

    $fields = mustBe(Fields::class, $blueprint->fields()->addValues([
        'outer' => ['alternate_name' => [[
            '_id' => 'one', 'type' => 'alternate', 'enabled' => true,
            'person_name' => rowName(['middle_name' => ['text' => '', 'phonetic_text' => '']]),
        ]]],
    ]), 'the filled fields');
    $fieldsValidator = mustBe(FieldsValidator::class, $fields->validator(), 'the validator of the fields');
    $validator = mustBe(ValidatorContract::class, $fieldsValidator->validator(), 'the validator');

    expect(array_map(strval(...), array_keys($validator->errors()->toArray())))
        ->toBe(['outer.alternate_name.0.person_name.middle_name.text']);
});

it('checks a name in a replicator inside nested groups by the name in that row (UAMS-Web/aether-people#523)', function (): void {
    $name = ['type' => 'person_name', 'include_nickname' => false, 'include_display_format' => false, 'validate' => ['required']];
    $replicator = ['type' => 'replicator', 'sets' => ['names' => ['sets' => ['alternate' => [
        'fields' => [['handle' => 'person_name', 'field' => $name]],
    ]]]]];
    $blueprint = Blueprint::makeFromFields([
        'outer' => ['type' => 'group', 'fields' => [['handle' => 'inner', 'field' => [
            'type' => 'group', 'fields' => [['handle' => 'alternate_name', 'field' => $replicator]],
        ]]]],
    ]);

    $fields = mustBe(Fields::class, $blueprint->fields()->addValues([
        'outer' => ['inner' => ['alternate_name' => [[
            '_id' => 'one', 'type' => 'alternate', 'enabled' => true,
            'person_name' => rowName(['middle_name' => ['text' => '', 'phonetic_text' => '']]),
        ]]]],
    ]), 'the filled fields');
    $fieldsValidator = mustBe(FieldsValidator::class, $fields->validator(), 'the validator of the fields');
    $validator = mustBe(ValidatorContract::class, $fieldsValidator->validator(), 'the validator');

    expect(array_map(strval(...), array_keys($validator->errors()->toArray())))
        ->toBe(['outer.inner.alternate_name.0.person_name.middle_name.text']);
});
