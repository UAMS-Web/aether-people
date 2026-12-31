<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use PHPUnit\Framework\Assert;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\People\ServiceProvider;

/**
 * The people blueprints and person-only fieldsets are served from the add-on (UAMS-Web/uams-statamic#281).
 *
 * The collection blueprints keep their handles. The fieldsets are served as
 * `aether-people::<handle>`, the namespace Statamic gives an add-on's
 * `resources/fieldsets/`, and the blueprints and fieldsets import them by that
 * name; a fieldset the host keeps is imported by its bare handle.
 *
 * The host's own fieldsets are stood in for by `tests/Fixtures/HostFieldsets/`, which
 * `scripts/generate-host-fieldset-stubs.php` writes from the add-on's references.
 *
 * @command  vendor/bin/pest tests/Integration/PeopleBlueprintsTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');
});

it("serves each collection blueprint under the collection's own namespace", function (string $collection, string $blueprint): void {
    // Make the collection, as the host's content does
    Collection::make($collection)->save();

    // List the blueprints the collection finds
    $listed = Collection::findByHandle($collection)?->entryBlueprints();
    if (! $listed instanceof IlluminateCollection) {
        throw new LogicException("The {$collection} collection listed no blueprints.");
    }

    expect($listed->map(fn (mixed $found): ?string => $found instanceof StatamicBlueprint ? $found->handle() : null)->all())->toBe([$blueprint])
        ->and(Blueprint::in("collections/{$collection}")->keys()->all())->toBe([$blueprint]);
})->with([
    'people' => ['people', 'person'],
    'people groups' => ['people_groups', 'people_group'],
]);

it('reads each collection blueprint from the add-on directory', function (string $collection): void {
    // Read the directory registered for the collection
    $registered = Blueprint::getAdditionalNamespaces()->get("collections.{$collection}");
    if (! is_string($registered)) {
        throw new LogicException("No directory is registered for the {$collection} collection.");
    }

    expect(realpath($registered))->toBe(realpath(__DIR__."/../../resources/collection-blueprints/{$collection}"))
        ->and(ServiceProvider::collectionBlueprintPath($collection))->toBe($registered);
})->with(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);

it('imports the SEO fields from aether-seo, so the person blueprint needs no host SEO fieldset (UAMS-Web/aether-people#472)', function (): void {
    // The stand-ins hold no SEO fieldset, so only a namespaced import can supply its field
    expect(Fieldset::find('uamsweb_entry_sitemap'))->toBeNull();

    // Resolve the person blueprint as the collection serves it
    Collection::make('people')->save();
    $blueprint = Blueprint::in('collections/people')->get('person');

    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The people collection listed no person blueprint.');
    }

    expect($blueprint->hasField('include_in_xml_sitemap'))->toBeTrue();
});

it('puts the Public pages field in the person sidebar as a computed field, so a save writes nothing for it (UAMS-Web/aether-people#551)', function (): void {
    Collection::make('people')->save();
    $blueprint = Blueprint::in('collections/people')->get('person');

    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The people collection listed no person blueprint.');
    }

    $field = $blueprint->field('public_pages');

    if (! $field instanceof Field) {
        throw new LogicException('The person blueprint has no public_pages field.');
    }

    // The blueprint's other fields need fieldtypes the host supplies, so only this field is processed
    $fields = new Fields([['handle' => 'public_pages', 'field' => $field->config()]]);
    $processed = mustBe(Fields::class, mustBe(Fields::class, $fields->addValues(['public_pages' => 'something']), 'the fields')->process(), 'the processed fields');
    $saved = mustBe(IlluminateCollection::class, $processed->values(), 'the saved values')->all();
    $sections = data_get($blueprint->contents(), 'tabs.sidebar.sections');
    Assert::assertIsArray($sections);
    $sidebar = collect($sections)->pluck('fields')->flatten(1)->pluck('handle');

    expect($field->type())->toBe('public_pages')
        ->and($field->visibility())->toBe('computed')
        ->and($sidebar->contains('public_pages'))->toBeTrue()
        ->and($saved)->not->toHaveKey('public_pages');
});

it('serves every add-on fieldset under the add-on namespace', function (string $handle): void {
    expect(Fieldset::find("aether-people::{$handle}"))->not->toBeNull();
})->with(fn (): array => array_map(
    fn (string $path): string => basename($path, '.yaml'),
    glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [],
));

it('serves no person-only fieldset from the host', function (string $handle): void {
    expect(Fieldset::find($handle))->toBeNull();
})->with(fn (): array => array_values(array_diff(
    array_map(
        fn (string $path): string => basename($path, '.yaml'),
        glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [],
    ),
    // The host keeps a fieldset of this name for the identifiers it reaches itself, so only
    // the person-only fields are served here (UAMS-Web/uams-statamic#1877)
    ['uamsweb_common_identifiers'],
)));

it('serves the person-only identifier fields, and no other identifier, from the add-on', function (): void {
    $handles = Fieldset::find('aether-people::uamsweb_common_identifiers')?->fields()->all()->keys()->all();

    expect($handles)->toBe([
        'orcid_id',
        'researcherid',
        'scopus_author_id',
        'google_scholar_author_id',
        'pmid',
        'epic_ser_id',
        'workday_universal_id',
        'workday_employee_id',
        'workday_contingent_worker_id',
        'workday_student_id',
    ]);
});

/**
 * The person blueprint, as the people collection serves it.
 */
function personBlueprint(): StatamicBlueprint
{
    Collection::make('people')->save();

    $blueprint = Collection::findByHandle('people')?->entryBlueprint('person');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The people collection served no person blueprint.');
    }

    return $blueprint;
}

/**
 * A field of the person blueprint.
 */
function personField(string $handle): Field
{
    $field = personBlueprint()->field($handle);
    if (! $field instanceof Field) {
        throw new LogicException("The person blueprint has no {$handle} field.");
    }

    return $field;
}

it('records the trainee type in one select field in place of the per-type yes/no fields (UAMS-Web/aether-people#58)', function (): void {
    $field = personField('trainee_type');
    $options = $field->config()['options'] ?? null;

    expect($field->type())->toBe('select')
        ->and(is_array($options) ? array_column($options, 'key') : null)->toBe(['none', 'resident', 'fellow', 'intern', 'student'])
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->get('validate'))->toBe(['required_unless:clinical_separated_query,true', 'sometimes'])
        ->and($field->conditions())->toBe(['if' => ['uams_worker_query' => 'equals true']])
        ->and(personBlueprint()->hasField('resident_query'))->toBeFalse()
        ->and(personBlueprint()->hasField('fellow_query'))->toBeFalse();
});

it('holds an optional primary UAMS email address beside the Workday fields (UAMS-Web/aether-people#487)', function (): void {
    $field = personField('uams_email');

    expect($field->type())->toBe('email')
        ->and($field->get('validate'))->toBeNull()
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->conditions())->toBe([])
        ->and($field->get('instructions'))->toContain('never shown publicly');
});

it('shows each trainee-dependent field from the trainee type (UAMS-Web/aether-people#58)', function (string $handle, array $conditions): void {
    expect(personField($handle)->conditions())->toBe($conditions);
})->with([
    'the residency department' => ['resident_academic_department', ['if' => ['trainee_type' => 'equals resident']]],
    'the chief resident question' => ['resident_chief_query', ['if' => ['trainee_type' => 'equals resident']]],
    'the fellowship department' => ['fellow_academic_department', ['if' => ['trainee_type' => 'equals fellow']]],
    'the home country question for either trainee' => ['home_country_query', ['if' => ['trainee_type' => 'includes_any resident, fellow']]],
]);

it('names no per-type trainee field anywhere in the blueprints or fieldsets (UAMS-Web/aether-people#58)', function (): void {
    $files = array_merge(
        glob(__DIR__.'/../../resources/collection-blueprints/*/*.yaml') ?: [],
        glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [],
    );

    $naming = array_filter($files, fn (string $file): bool => preg_match('/\b(?:resident|fellow)_query\b/', (string) file_get_contents($file)) === 1);

    expect($files)->not->toBeEmpty()
        ->and(array_values($naming))->toBe([]);
});

it('says what Editors Only does to a person (UAMS-Web/aether-people#332)', function (): void {
    expect(personField('editors_only')->get('instructions'))
        ->toBe('Keeps this person out of people lists and search. Only editors and site admins can open their profile page.');
});
