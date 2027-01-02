<?php

declare(strict_types=1);

// cspell:ignore ˈeɪvə ɪɡˈzæmpəl ˈnɪk lɪn

use Illuminate\Support\Facades\Validator;
use Statamic\Fields\Field;
use UAMSWeb\Aether\People\Fieldtypes\PersonNamePronunciation;

/**
 * The `person_name_pronunciation` fieldtype, which keeps how each part of a legal name is said
 * beside `person_name` (UAMS-Web/aether-people#590).
 *
 * @command  vendor/bin/pest tests/Integration/Fieldtypes/PersonNamePronunciationFieldtypeTest.php
 */

/**
 * A `person_name_pronunciation` fieldtype bound to a field of the given handle.
 */
function pronunciationFieldtype(string $handle = 'name_pronunciation'): PersonNamePronunciation
{
    $field = new Field($handle, ['type' => 'person_name_pronunciation']);
    $fieldtype = mustBe(PersonNamePronunciation::class, $field->fieldtype(), 'person_name_pronunciation fieldtype');
    $fieldtype->setField($field);

    return $fieldtype;
}

it('is offered in no blueprint, with its component and icon', function (): void {
    $fieldtype = new PersonNamePronunciation;

    expect($fieldtype->selectable())->toBeFalse()
        ->and($fieldtype->selectableInForms())->toBeFalse()
        ->and($fieldtype->component())->toBe('person_name_pronunciation')
        ->and($fieldtype->icon())->toBe('fieldtype-users')
        ->and($fieldtype->rules())->toBe(['array']);
});

it('stores a part only when it has text, as the group it replaces did', function (mixed $submitted, array $stored): void {
    expect(pronunciationFieldtype()->process($submitted))->toBe($stored);
})->with([
    'every part' => [['first_name' => 'ˈeɪvə', 'middle_name' => 'lɪn', 'last_name' => 'ɪɡˈzæmpəl'], ['first_name' => 'ˈeɪvə', 'middle_name' => 'lɪn', 'last_name' => 'ɪɡˈzæmpəl']],
    'a part left empty' => [['first_name' => 'ˈeɪvə', 'middle_name' => null, 'last_name' => 'ɪɡˈzæmpəl'], ['first_name' => 'ˈeɪvə', 'last_name' => 'ɪɡˈzæmpəl']],
    'an empty string' => [['first_name' => '', 'middle_name' => '', 'last_name' => 'ɪɡˈzæmpəl'], ['last_name' => 'ɪɡˈzæmpəl']],
    'a part that is not text' => [['first_name' => 5, 'last_name' => ['x']], []],
    'a key that is not a part' => [['nickname' => 'ˈnɪk', 'first_name' => 'ˈeɪvə'], ['first_name' => 'ˈeɪvə']],
    'nothing' => [null, []],
    'text' => ['ˈeɪvə', []],
]);

it('gives the publish form every part, with none for a part without text', function (): void {
    expect(pronunciationFieldtype()->preProcess(['first_name' => 'ˈeɪvə']))->toBe(['first_name' => 'ˈeɪvə', 'middle_name' => null, 'last_name' => null])
        ->and(pronunciationFieldtype()->preProcess(null))->toBe(['first_name' => null, 'middle_name' => null, 'last_name' => null])
        ->and(pronunciationFieldtype()->augment(['last_name' => 'ɪɡˈzæmpəl']))->toBe(['first_name' => null, 'middle_name' => null, 'last_name' => 'ɪɡˈzæmpəl']);
});

it('checks each part holds IPA symbols only, or nothing', function (): void {
    // The rule belongs to the host site; this stand-in refuses slashes, brackets and ASCII capitals, which is
    // enough to show each refusal is reported on the part it belongs to
    Validator::extend('international_phonetic_alphabet', static fn (string $attribute, mixed $value): bool => \is_string($value) && preg_match('#[/\[\]A-Z]#', $value) !== 1);

    $rules = pronunciationFieldtype()->extraRules();

    expect($rules)->toBe([
        'name_pronunciation.first_name' => ['nullable', 'string', 'international_phonetic_alphabet'],
        'name_pronunciation.middle_name' => ['nullable', 'string', 'international_phonetic_alphabet'],
        'name_pronunciation.last_name' => ['nullable', 'string', 'international_phonetic_alphabet'],
    ]);

    $valid = Validator::make(
        ['name_pronunciation' => ['first_name' => 'ˈeɪvə', 'middle_name' => null, 'last_name' => 'ɪɡˈzæmpəl']],
        $rules,
    );
    $invalid = Validator::make(
        ['name_pronunciation' => ['first_name' => 'Ava', 'middle_name' => null, 'last_name' => '/ɪɡˈzæmpəl/']],
        $rules,
    );

    expect($valid->passes())->toBeTrue()
        ->and($invalid->fails())->toBeTrue()
        ->and(array_keys($invalid->errors()->messages()))->toBe(['name_pronunciation.first_name', 'name_pronunciation.last_name']);
});

it('names the part a message belongs to, and has no rules or names outside a field', function (): void {
    expect(pronunciationFieldtype()->extraValidationAttributes())->toBe([
        'name_pronunciation.first_name' => 'First Name (Phonetic Text)',
        'name_pronunciation.middle_name' => 'Middle Name (Phonetic Text)',
        'name_pronunciation.last_name' => 'Last Name (Phonetic Text)',
    ])
        ->and(new PersonNamePronunciation()->extraRules())->toBe([])
        ->and(new PersonNamePronunciation()->extraValidationAttributes())->toBe([]);
});

it('keys the rules by the part alone when the field has no handle', function (): void {
    $field = new Field(null, ['type' => 'person_name_pronunciation']);
    $fieldtype = mustBe(PersonNamePronunciation::class, $field->fieldtype(), 'person_name_pronunciation fieldtype');
    $fieldtype->setField($field);

    expect(array_keys($fieldtype->extraRules()))->toBe(['.first_name', '.middle_name', '.last_name']);
});
