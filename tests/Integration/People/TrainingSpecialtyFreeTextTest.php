<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\YAML;
use Statamic\Fields\Field;
use Statamic\Fields\FieldRepository;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Validator as FieldsValidator;

/**
 * Each training row type with a `specialty` input carries a permanent
 * `specialty_free_text` field directly above it (UAMS-Web/aether-people#402, un-deprecated in #433).
 *
 * @command  vendor/bin/pest tests/Integration/People/TrainingSpecialtyFreeTextTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');
});

/**
 * The five training row types that take a specialty, each with the label of
 * its free-text field and the rules its `specialty` input carries.
 *
 * @return array<string, array{string, list<string>}>
 */
function trainingFreeTextSets(): array
{
    return [
        'medical_fellowship' => ['Subspecialty (Free Text)', ['required', 'specialty_taxonomy_term_type:subspecialty']],
        'medical_residency' => ['Specialty (Free Text)', ['required', 'specialty_taxonomy_term_type:specialty']],
        'medical_internship' => ['Specialty (Free Text)', ['required', 'specialty_taxonomy_term_type:specialty']],
        'medical_externship' => ['Specialty (Free Text)', ['required']],
        'medical_postdoctoral_fellowship' => ['Specialty/Subspecialty (Free Text)', ['required']],
    ];
}

/**
 * The fields of the shipped background fieldset, in order.
 *
 * @return list<array<string, mixed>>
 */
function backgroundFieldsetEntries(): array
{
    $parsed = mustBeStringKeyed(YAML::file(__DIR__.'/../../../resources/fieldsets/uamsweb_common_people_background.yaml')->parse(), 'the background fieldset');
    $entries = [];
    foreach (mustBeArray($parsed['fields'] ?? null, 'the background fieldset fields') as $entry) {
        $entries[] = mustBeStringKeyed($entry, 'a background fieldset field');
    }

    return $entries;
}

/**
 * One entry of the background fieldset by handle.
 *
 * @return array<string, mixed>
 */
function backgroundFieldsetEntry(string $handle): array
{
    foreach (backgroundFieldsetEntries() as $entry) {
        if (($entry['handle'] ?? null) === $handle) {
            return $entry;
        }
    }

    throw new LogicException("The background fieldset has no {$handle} field.");
}

/**
 * The fields of one set of a replicator in the background fieldset, as shipped, keyed in order by handle.
 *
 * @param  list<string>  $path  Handles of the replicator's nested set groups, then the set.
 * @return array<string, array<string, mixed>>
 */
function backgroundSetEntries(string $replicator, array $path): array
{
    $node = mustBeStringKeyed(backgroundFieldsetEntry($replicator)['field'] ?? null, "the {$replicator} field");
    $sets = mustBeStringKeyed($node['sets'] ?? null, "the {$replicator} sets");
    foreach ($path as $index => $handle) {
        $set = mustBeStringKeyed($sets[$handle] ?? null, "the {$handle} set");
        if ($index === count($path) - 1) {
            $entries = [];
            foreach (mustBeArray($set['fields'] ?? null, "the {$handle} fields") as $entry) {
                $entry = mustBeStringKeyed($entry, "a {$handle} field");
                $entries[mustBeString($entry['handle'] ?? null, 'a field handle')] = $entry;
            }

            return $entries;
        }

        $sets = mustBeStringKeyed($set['sets'] ?? null, "the {$handle} nested sets");
    }

    throw new LogicException("The {$replicator} replicator has no set at that path.");
}

/**
 * The fields of one training row type, keyed in order by handle.
 *
 * @return array<string, array<string, mixed>>
 */
function trainingSetEntries(string $set): array
{
    return backgroundSetEntries('training', ['medical_training', $set]);
}

/**
 * One field of a row type with its referenced definition and its override merged, as the replicator builds it.
 *
 * @param  array<string, mixed>  $entry
 */
function trainingResolvedField(array $entry): Field
{
    $handle = mustBeString($entry['handle'] ?? null, 'a field handle');
    if (! is_string($entry['field'] ?? null)) {
        return new Field($handle, mustBeStringKeyed($entry['field'] ?? null, "the {$handle} definition"));
    }

    $found = mustBe(Field::class, app(FieldRepository::class)->find($entry['field']), "the {$handle} reference");
    $override = array_key_exists('config', $entry) ? mustBeStringKeyed($entry['config'], "the {$handle} override") : [];

    return new Field($handle, [...$found->config(), ...$override]);
}

it('puts the free-text field directly above the specialty input of each of the five row types', function (string $set): void {
    $handles = array_keys(trainingSetEntries($set));
    $position = array_search('specialty', $handles, true);

    expect($position)->toBeInt()
        ->and($handles[(int) $position - 1] ?? null)->toBe('specialty_free_text')
        ->and(array_count_values($handles)['specialty_free_text'])->toBe(1);
})->with(array_keys(trainingFreeTextSets()));

it('labels the free-text field after the specialty input of its row type', function (string $set, string $label): void {
    $config = trainingResolvedField(trainingSetEntries($set)['specialty_free_text'])->config();

    expect($config['display'])->toBe($label);
})->with(array_map(static fn (string $set, array $row): array => [$set, $row[0]], array_keys(trainingFreeTextSets()), trainingFreeTextSets()));

it('declares the free-text field as plain, permanent, not required, not localizable text that always shows (UAMS-Web/aether-people#433)', function (string $set): void {
    $config = trainingResolvedField(trainingSetEntries($set)['specialty_free_text'])->config();

    expect($config['type'])->toBe('text')
        ->and($config['localizable'])->toBeFalse()
        ->and($config)->not->toHaveKey('validate')
        ->and($config['instructions'])->toContain('matches no term')
        ->and($config['instructions'])->toContain('Choose the term when one fits')
        ->and($config['instructions'])->not->toContain('Deprecated')
        ->and($config['instructions'])->not->toContain('clear')
        ->and($config)->not->toHaveKey('if');
})->with(array_keys(trainingFreeTextSets()));

it('leaves the rules of each specialty input as they were', function (string $set, string $label, array $rules): void {
    $config = trainingResolvedField(trainingSetEntries($set)['specialty'])->config();

    expect($config['validate'])->toBe($rules);
})->with(array_map(static fn (string $set, array $row): array => [$set, $row[0], $row[1]], array_keys(trainingFreeTextSets()), trainingFreeTextSets()));

it('fails a row left with free text and no specialty term on the specialty input only', function (string $set): void {
    $entries = trainingSetEntries($set);
    $specialty = trainingResolvedField($entries['specialty'])->config();

    // The term input and its term-type rule need fieldtypes and a taxonomy only the host registers, so a text
    // input stands in and keeps the presence rule the shipped input carries
    $rules = is_array($specialty['validate'] ?? null) ? $specialty['validate'] : [];
    $specialty = ['type' => 'text', 'validate' => in_array('required', $rules, true) ? ['required'] : []];

    $fields = mustBe(Fields::class, Blueprint::makeFromFields([
        'specialty_free_text' => trainingResolvedField($entries['specialty_free_text'])->config(),
        'specialty' => $specialty,
    ])->fields()->addValues(['specialty_free_text' => 'Pediatric Cardiology', 'specialty' => null]), 'the training fields');

    $failing = [];
    try {
        mustBe(FieldsValidator::class, $fields->validator(), 'the training validator')->validate();
    } catch (ValidationException $validationException) {
        $failing = array_keys(mustBeStringKeyed($validationException->errors(), 'the validation errors'));
    }

    expect($failing)->toBe(['specialty']);
})->with(array_keys(trainingFreeTextSets()));

it('adds no free-text field to the post-secondary education row type, whose specialty is a field of study', function (): void {
    $handles = array_keys(backgroundSetEntries('education', ['education_set_group', 'post_secondary']));

    expect($handles)->toContain('specialty')->not->toContain('specialty_free_text');
});

it('accepts a row with the free-text field filled or left out, since the field is never required', function (): void {
    $config = trainingResolvedField(trainingSetEntries('medical_residency')['specialty_free_text'])->config();

    foreach ([['specialty_free_text' => 'Pediatric Cardiology'], []] as $values) {
        $fields = mustBe(Fields::class, Blueprint::makeFromFields(['specialty_free_text' => $config])->fields()->addValues($values), 'the free-text field');
        $validator = mustBe(FieldsValidator::class, $fields->validator(), 'the free-text validator');

        $failed = false;
        try {
            $validator->validate();
        } catch (ValidationException) {
            $failed = true;
        }

        expect($failed)->toBeFalse();
    }
});

it('puts the deprecated degree free-text field directly above the degree input of the post-secondary row type (UAMS-Web/aether-people#410)', function (): void {
    $entries = backgroundSetEntries('education', ['education_set_group', 'post_secondary']);
    $handles = array_keys($entries);
    $position = array_search('activity', $handles, true);

    $freeText = trainingResolvedField($entries['degree_free_text'])->config();
    $degree = trainingResolvedField($entries['activity'])->config();

    expect($position)->toBeInt()
        ->and($handles[(int) $position - 1] ?? null)->toBe('degree_free_text')
        ->and(array_count_values($handles)['degree_free_text'])->toBe(1)
        ->and($freeText['type'])->toBe('text')
        ->and($freeText['display'])->toBe('Degree (Free Text)')
        ->and($freeText['localizable'])->toBeFalse()
        ->and($freeText)->not->toHaveKey('validate')
        ->and($freeText['instructions'])->toContain('Deprecated')
        ->and($freeText['instructions'])->toContain('degree input')
        ->and($freeText['instructions'])->toContain('clear')
        ->and($freeText['if'])->toBe(['degree_free_text' => 'not empty'])
        ->and($degree['validate'])->toBe(['required'])
        ->and($degree['max_items'])->toBe(1);
});

it('adds no degree free-text field to any education row type but the post-secondary one', function (): void {
    $education = mustBeStringKeyed(backgroundFieldsetEntry('education')['field'] ?? null, 'the education field');
    $group = mustBeStringKeyed(mustBeStringKeyed($education['sets'] ?? null, 'the education sets')['education_set_group'] ?? null, 'the education set group');

    $withField = [];
    foreach (array_keys(mustBeStringKeyed($group['sets'] ?? null, 'the education row types')) as $set) {
        if (array_key_exists('degree_free_text', backgroundSetEntries('education', ['education_set_group', $set]))) {
            $withField[] = $set;
        }
    }

    expect($withField)->toBe(['post_secondary']);
});

it('asks the chief question as `chief_query` on the residency and fellowship rows, directly after the specialty input (UAMS-Web/aether-people#413)', function (string $set, string $label): void {
    $entries = trainingSetEntries($set);
    $handles = array_keys($entries);
    $position = array_search('specialty', $handles, true);

    expect($position)->toBeInt()
        ->and($handles[(int) $position + 1] ?? null)->toBe('chief_query')
        ->and(array_count_values($handles)['chief_query'])->toBe(1);

    $field = trainingResolvedField($entries['chief_query']);

    // The shared Yes/No boolean, reached by reference and still stored as a boolean
    expect($entries['chief_query']['field'] ?? null)->toBe('aether-shared::uamsweb_common.true_false')
        ->and($field->type())->toBe('true_false')
        ->and($field->display())->toBe($label)
        ->and($field->get('label_true'))->toBe('Yes')
        ->and($field->get('label_false'))->toBe('No')
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->get('replicator_preview'))->toBeFalse();
})->with([
    'residency' => ['medical_residency', 'As Chief Resident?'],
    'fellowship' => ['medical_fellowship', 'As Chief Fellow?'],
]);

it('requires the chief question on both rows and keeps the old handle out of the fieldset', function (string $set): void {
    $config = trainingResolvedField(trainingSetEntries($set)['chief_query'])->config();

    expect($config['validate'] ?? null)->toBe(['required'])
        ->and(file_get_contents(__DIR__.'/../../../resources/fieldsets/uamsweb_common_people_background.yaml'))->not->toContain('chief_resident');
})->with(['medical_residency', 'medical_fellowship']);

it('carries the chief question on no other training row', function (): void {
    foreach (['medical_internship', 'medical_externship', 'medical_postdoctoral_fellowship'] as $set) {
        expect(array_keys(trainingSetEntries($set)))->not->toContain('chief_query');
    }
});

it('puts a permanent free-text field of study directly below the field of study input of the post-secondary row type (UAMS-Web/aether-people#422)', function (): void {
    $entries = backgroundSetEntries('education', ['education_set_group', 'post_secondary']);
    $handles = array_keys($entries);
    $position = array_search('specialty', $handles, true);

    $freeText = trainingResolvedField($entries['field_of_study_free_text'])->config();

    expect($position)->toBeInt()
        ->and($handles[(int) $position + 1] ?? null)->toBe('field_of_study_free_text')
        ->and(array_count_values($handles)['field_of_study_free_text'])->toBe(1)
        ->and($freeText['type'])->toBe('text')
        ->and($freeText['display'])->toBe('Field of Study (Free Text)')
        ->and($freeText['localizable'])->toBeFalse()
        ->and($freeText['instructions'])->toContain('matches no term')
        ->and($freeText['instructions'])->toContain('Choose the term when one fits')
        // Unlike the deprecated degree free-text field, it always shows and is never required
        ->and($freeText)->not->toHaveKey('if')
        ->and($freeText)->not->toHaveKey('validate')
        ->and($freeText)->not->toHaveKey('max_items');
});

it('adds the free-text field of study to no education row type but the post-secondary one', function (): void {
    $education = mustBeStringKeyed(backgroundFieldsetEntry('education')['field'] ?? null, 'the education field');
    $group = mustBeStringKeyed(mustBeStringKeyed($education['sets'] ?? null, 'the education sets')['education_set_group'] ?? null, 'the education set group');

    $withField = [];
    foreach (array_keys(mustBeStringKeyed($group['sets'] ?? null, 'the education row types')) as $set) {
        if (array_key_exists('field_of_study_free_text', backgroundSetEntries('education', ['education_set_group', $set]))) {
            $withField[] = $set;
        }
    }

    expect($withField)->toBe(['post_secondary']);
});

it('saves a post-secondary row with only free text, and one with only a term (UAMS-Web/aether-people#422)', function (): void {
    $entries = backgroundSetEntries('education', ['education_set_group', 'post_secondary']);
    $freeText = trainingResolvedField($entries['field_of_study_free_text'])->config();
    $term = trainingResolvedField($entries['specialty'])->config();

    // Neither input is required, so a row may fill either one alone (the term input is a host fieldtype, so its own save is not run here)
    expect($term)->not->toHaveKey('validate')
        ->and($freeText)->not->toHaveKey('validate');

    // The free text saves filled (a row with no term) and empty (a row with only a term)
    foreach ([['field_of_study_free_text' => 'Health Informatics at UAMS'], []] as $values) {
        $fields = mustBe(Fields::class, Blueprint::makeFromFields(['field_of_study_free_text' => $freeText])->fields()->addValues($values), 'the free-text field');
        $validator = mustBe(FieldsValidator::class, $fields->validator(), 'the free-text validator');

        $failed = false;
        try {
            $validator->validate();
        } catch (ValidationException) {
            $failed = true;
        }

        expect($failed)->toBeFalse();
    }
});
