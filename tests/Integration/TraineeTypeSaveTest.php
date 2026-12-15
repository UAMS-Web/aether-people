<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Entry as EntryItem;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\People\Support\TraineeType;

/**
 * Every kind of trainee is recorded in `trainee_type` (UAMS-Web/aether-people#335).
 *
 * The field offers no trainee, resident, fellow, intern and student, and each value goes through
 * the Control Panel's processing and validation and is stored and read back as it was given. The
 * `resident` and `fellow` keys are the ones stored before interns and students were added, so an
 * entry carrying either reads back unchanged.
 *
 * @command  vendor/bin/pest tests/Integration/TraineeTypeSaveTest.php
 */
beforeEach(function (): void {
    // Keep the saved people collection and entries out of the tracked fixtures directory
    $directory = storage_path('framework/testing/trainee-type-save/'.uniqid('', true));
    File::ensureDirectoryExists($directory);
    $this->traineeTypeDirectory = $directory;
    isolateStacheIn($directory.'/stache');

    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

    $people = Collection::make('people');
    $people->sites(['default']);
    $people->save();
});

afterEach(function (): void {
    File::deleteDirectory((string) $this->traineeTypeDirectory);
});

/**
 * The shipped `trainee_type` field of the `person` blueprint.
 */
function traineeTypeField(): Field
{
    $blueprint = mustBe(StatamicBlueprint::class, Collection::findByHandle('people')?->entryBlueprint('person'), 'the person blueprint');

    return mustBe(Field::class, $blueprint->field(TraineeType::FIELD), 'the trainee type field');
}

it('offers every kind of trainee, under labels that do not say medical', function (): void {
    $field = traineeTypeField();
    $options = mustBeArray($field->config()['options'] ?? null, 'the trainee type options');

    expect(array_column($options, 'value', 'key'))->toBe([
        'none' => 'Not a trainee',
        'resident' => 'Resident',
        'fellow' => 'Fellow',
        'intern' => 'Intern',
        'student' => 'Student',
    ])
        ->and($field->display())->toBe('Is the person a trainee?')
        ->and(mustBeString($field->get('instructions'), 'the trainee type instructions'))
        ->toBe('A resident, a fellow, an intern or a student is a trainee. Choose "Not a trainee" for everyone else.');
});

it('saves and reads back each trainee type', function (string $value): void {
    $shipped = traineeTypeField();

    // Validate and process the value as the Control Panel's entry update does, with the question shown
    $fields = mustBe(Fields::class, Blueprint::makeFromFields([TraineeType::FIELD => $shipped->config()])->fields()->addValues([TraineeType::FIELD => $value]), 'the trainee type fields');
    mustBe(Validator::class, $fields->validator(), 'the trainee type validator')->validate();
    $processedFields = mustBe(Fields::class, $fields->process(), 'the processed trainee type fields');
    $processed = mustBe(Illuminate\Support\Collection::class, $processedFields->values(), 'the processed values')->get(TraineeType::FIELD);

    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->blueprint('person');
    $entry->locale('default');
    $entry->id('trainee-'.$value);
    $entry->slug('trainee-'.$value);
    $entry->data(['title' => 'Trainee', TraineeType::FIELD => $processed]);
    $entry->saveQuietly();

    Stache::clear();
    $stored = mustBe(EntryItem::class, Entry::find('trainee-'.$value), 'the saved entry');

    expect($processed)->toBe($value)
        ->and($stored->get(TraineeType::FIELD))->toBe($value)
        ->and(mustBe(Field::class, mustBe(Field::class, $shipped->setValue($stored->get(TraineeType::FIELD)), 'the trainee type field')->preProcess(), 'the trainee type field')->value())->toBe($value);
})->with(['none', 'resident', 'fellow', 'intern', 'student']);
