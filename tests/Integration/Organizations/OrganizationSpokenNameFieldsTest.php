<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;

/**
 * The organization spoken name takes three fields in place of the pronunciation
 * group, and `Inherit Public Label` is a Yes/No input (UAMS-Web/aether-people#389).
 *
 * The validation runs the shipped blueprint's own fields, with their rules and
 * conditions as shipped, through Statamic's field validator, as the Control
 * Panel's entry update does. The rest of the blueprint is left out: it needs
 * fieldtypes only the host registers.
 *
 * @command  vendor/bin/pest tests/Integration/Organizations/OrganizationSpokenNameFieldsTest.php
 */
beforeEach(function (): void {
    // The Yes/No input is a `true_false` field from aether-fieldtypes, whose provider the test app does not boot
    TrueFalse::register();

    // The host's rules for the pair's values; stand-ins that accept every value keep them out of these cases
    Validator::extend('name', static fn (): bool => true);
    Validator::extend('international_phonetic_alphabet', static fn (): bool => true);

    Collection::make('organizations')->save();
});

/**
 * One of the organization blueprints, as the collection serves it.
 */
function spokenNameBlueprint(string $handle): StatamicBlueprint
{
    $blueprint = Collection::findByHandle('organizations')?->entryBlueprint($handle);
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException("The organizations collection served no {$handle} blueprint.");
    }

    return $blueprint;
}

/**
 * A field of the shipped `organization` blueprint.
 */
function spokenNameField(string $handle): Field
{
    $field = spokenNameBlueprint('organization')->field($handle);
    if (! $field instanceof Field) {
        throw new LogicException("The organization blueprint has no {$handle} field.");
    }

    return $field;
}

/**
 * The handles of the fields under test.
 *
 * @var list<string>
 */
const SPOKEN_NAME_HANDLES = [
    'name_spoken_differs_query',
    'name_spoken',
    'name_phonetic_text',
    'inherit_public_label_query',
    'public_label',
];

/**
 * The fields under test that fail validation for a submitted entry, sorted.
 *
 * @param  array<string, mixed>  $values
 * @return list<string>
 */
function spokenNameFailing(array $values): array
{
    $config = [];
    foreach (SPOKEN_NAME_HANDLES as $handle) {
        $config[$handle] = spokenNameField($handle)->config();
    }

    $fields = mustBe(Fields::class, Blueprint::makeFromFields($config)->fields()->addValues($values), 'the organization fields');
    $validator = mustBe(FieldsValidator::class, $fields->validator(), 'the organization fields validator')
        ->withReplacements(['id' => 'organization-under-test', 'collection' => 'organizations', 'site' => 'default']);

    $failing = [];
    try {
        mustBe(FieldsValidator::class, $validator, 'the organization fields validator')->validate();
    } catch (ValidationException $validationException) {
        foreach (array_keys(mustBeStringKeyed($validationException->errors(), 'the validation errors')) as $key) {
            $failing[] = explode('.', $key)[0];
        }
    }

    $failing = array_values(array_unique($failing));
    sort($failing);

    return $failing;
}

it('replaces the pronunciation group with the three spoken name fields', function (): void {
    $handles = [];
    foreach (spokenNameBlueprint('organization')->fields()->all() as $field) {
        $handles[] = mustBe(Field::class, $field, 'an organization field')->handle();
    }

    $position = array_search('name', $handles, true);

    expect($handles)->not->toContain('name_pronunciation')
        ->and(array_slice($handles, (int) $position + 1, 3))->toBe(['name_spoken_differs_query', 'name_spoken', 'name_phonetic_text']);
});

it('keeps the pronunciation group off the external organization blueprint', function (): void {
    $external = spokenNameBlueprint('external_organization');

    expect($external->hasField('name_pronunciation'))->toBeFalse()
        ->and($external->hasField('name_spoken'))->toBeFalse()
        ->and($external->hasField('name_phonetic_text'))->toBeFalse();
});

it('asks whether the name is said differently as a Yes/No input that starts unset', function (): void {
    $field = spokenNameField('name_spoken_differs_query');

    expect($field->type())->toBe('true_false')
        ->and($field->config())->not->toHaveKey('default')
        ->and($field->defaultValue())->toBeNull()
        ->and($field->config()['validate'] ?? null)->toBe(['required', 'sometimes'])
        ->and($field->conditions())->toHaveKey('if.schema_object', 'equals empty');
});

it('shows the spoken name text only when the answer is yes', function (): void {
    $field = spokenNameField('name_spoken');

    expect($field->type())->toBe('text')
        ->and($field->conditions()['if'] ?? null)->toBe(['schema_object' => 'equals empty', 'name_spoken_differs_query' => 'equals true']);
});

it('keeps the phonetic text always shown, with the transcription panel and no text input', function (): void {
    $field = spokenNameField('name_phonetic_text');
    $config = $field->config();

    expect($field->type())->toBe('text_phonetic_pair')
        ->and($config['include_text'] ?? null)->toBeFalse()
        ->and($config['include_phonetic_instructions'] ?? null)->toBeTrue()
        ->and($field->conditions()['if'] ?? null)->toBe(['schema_object' => 'equals empty']);
});

it('cannot be saved until the Yes/No question is answered', function (mixed $answer, array $failing): void {
    expect(spokenNameFailing([
        'name_spoken_differs_query' => $answer,
        'name_spoken' => 'You Ams',
        'inherit_public_label_query' => true,
    ]))->toBe($failing);
})->with([
    'unset' => [null, ['name_spoken_differs_query']],
    'no' => [false, []],
    'yes' => [true, []],
]);

it('requires the spoken name only after a yes', function (array $values, array $failing): void {
    // A field hidden by its condition is left out of the save, as the Control Panel form does
    expect(spokenNameFailing([...mustBeStringKeyed($values, 'the submitted values'), 'inherit_public_label_query' => true]))->toBe($failing);
})->with([
    'yes with no spoken name' => [['name_spoken_differs_query' => true, 'name_spoken' => null], ['name_spoken']],
    'yes with a spoken name' => [['name_spoken_differs_query' => true, 'name_spoken' => 'You Ams'], []],
    'no, the spoken name left out' => [['name_spoken_differs_query' => false], []],
]);

it('accepts the phonetic text empty or filled', function (mixed $value): void {
    expect(spokenNameFailing([
        'name_spoken_differs_query' => false,
        'name_phonetic_text' => $value,
        'inherit_public_label_query' => true,
    ]))->toBe([]);
})->with([
    'empty' => [['text' => '', 'phonetic_text' => '']],
    'filled' => [['text' => '', 'phonetic_text' => "\u{0259}\u{02C8}ju"]],
]);

it('makes Inherit Public Label a required Yes/No input that answers no unless set', function (): void {
    $field = spokenNameField('inherit_public_label_query');

    expect($field->type())->toBe('true_false')
        ->and($field->config()['default'] ?? null)->toBeFalse()
        ->and($field->config()['validate'] ?? null)->toBe(['required', 'sometimes'])
        ->and($field->config()['display'] ?? null)->toBe('Inherit Public Label');
});

it('asks for a public label only while the entry does not inherit', function (array $values, array $failing): void {
    // A field hidden by its condition is left out of the save, as the Control Panel form does
    expect(spokenNameFailing(['name_spoken_differs_query' => false, ...mustBeStringKeyed($values, 'the submitted values')]))->toBe($failing);
})->with([
    'no, with no label' => [['inherit_public_label_query' => false, 'public_label' => null], ['public_label']],
    'no, with a label' => [['inherit_public_label_query' => false, 'public_label' => 'Institute for Digital Health and Innovation'], []],
    'yes, the label left out' => [['inherit_public_label_query' => true], []],
    'unset' => [['inherit_public_label_query' => null], ['inherit_public_label_query']],
]);
