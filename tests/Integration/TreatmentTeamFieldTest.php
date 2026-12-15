<?php

declare(strict_types=1);

use Illuminate\Support\Collection as LaravelCollection;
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
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;
use UAMSWeb\Aether\People\Support\TreatmentTeam;

/**
 * The `person` blueprint asks whether a provider is part of a treatment team
 * (UAMS-Web/aether-people#342, decided on UAMS-Web/aether-clinical#185 and UAMS-Web/aether-clinical#186).
 *
 * The question is a yes/no switch, off by default, shown under the same conditions as the
 * other clinical provider fields: a clinical role with direct patient care. Each answer is
 * validated and processed by the shipped field, saved on a `people` entry and read back, and
 * an entry that was never asked reads as not on a treatment team.
 *
 * @command  vendor/bin/pest tests/Integration/TreatmentTeamFieldTest.php
 */
beforeEach(function (): void {
    // Keep the saved people collection and entries out of the tracked fixtures directory
    $directory = storage_path('framework/testing/treatment-team-field/'.uniqid('', true));
    File::ensureDirectoryExists($directory);
    $this->treatmentTeamDirectory = $directory;
    isolateStacheIn($directory.'/stache');

    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

    // The switch is a `true_false` field from aether-fieldtypes, whose provider the test app does not boot
    TrueFalse::register();

    $people = Collection::make('people');
    $people->sites(['default']);
    $people->save();
});

afterEach(function (): void {
    File::deleteDirectory((string) $this->treatmentTeamDirectory);
});

/**
 * The shipped treatment-team field of the `person` blueprint.
 */
function treatmentTeamField(): Field
{
    $blueprint = mustBe(StatamicBlueprint::class, Collection::findByHandle('people')?->entryBlueprint('person'), 'the person blueprint');

    return mustBe(Field::class, $blueprint->field(TreatmentTeam::FIELD), 'the treatment team field');
}

/**
 * Save a `people` entry carrying the given data, and read it back from a cleared Stache.
 *
 * @param  array<string, mixed>  $data
 */
function treatmentTeamSaved(string $id, array $data): EntryItem
{
    /** @var EntryItem $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->blueprint('person');
    $entry->locale('default');
    $entry->id($id);
    $entry->slug($id);
    $entry->data(['title' => 'Provider', ...$data]);
    $entry->saveQuietly();

    Stache::clear();

    return mustBe(EntryItem::class, Entry::find($id), 'the saved entry');
}

it('asks the question as a switch, off by default, with the other clinical provider fields', function (): void {
    $field = treatmentTeamField();
    $disable = mustBe(StatamicBlueprint::class, Collection::findByHandle('people')?->entryBlueprint('person'), 'the person blueprint')
        ->field('clinical_profile_disable_query');

    expect($field->type())->toBe('true_false')
        ->and($field->display())->toBe('Is this provider part of a treatment team?')
        ->and($field->defaultValue())->toBeFalse()
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->conditions())->toBe(['if' => ['clinical_role_query' => 'equals true', 'direct_patient_care_query' => 'equals true']])
        ->and($field->conditions())->toBe(mustBe(Field::class, $disable, 'the disable field')->conditions());
});

it('saves and reads back each answer', function (bool $answer): void {
    $shipped = treatmentTeamField();

    // Validate and process the answer as the Control Panel's entry update does, with the question shown
    $fields = mustBe(Fields::class, Blueprint::makeFromFields([TreatmentTeam::FIELD => $shipped->config()])->fields()->addValues([TreatmentTeam::FIELD => $answer]), 'the treatment team fields');
    mustBe(Validator::class, $fields->validator(), 'the treatment team validator')->validate();
    $processedFields = mustBe(Fields::class, $fields->process(), 'the processed treatment team fields');
    $processed = mustBe(LaravelCollection::class, $processedFields->values(), 'the processed values')->get(TreatmentTeam::FIELD);

    $stored = treatmentTeamSaved('provider-'.($answer ? 'on' : 'off'), [TreatmentTeam::FIELD => $processed]);

    expect($processed)->toBe($answer)
        ->and($stored->get(TreatmentTeam::FIELD))->toBe($answer)
        ->and(TreatmentTeam::isMember($stored->get(TreatmentTeam::FIELD)))->toBe($answer);
})->with(['on' => true, 'off' => false]);

it('reads a provider who was never asked as not on a treatment team', function (): void {
    $stored = treatmentTeamSaved('provider-unasked', []);

    // The form shows the default, and the stored data reads as no
    $shown = mustBe(Field::class, mustBe(Field::class, treatmentTeamField()->setValue($stored->get(TreatmentTeam::FIELD)), 'the treatment team field')->preProcess(), 'the treatment team field');

    expect($stored->get(TreatmentTeam::FIELD))->toBeNull()
        ->and(TreatmentTeam::isMember($stored->get(TreatmentTeam::FIELD)))->toBeFalse()
        ->and($shown->value())->toBeFalse();
});
