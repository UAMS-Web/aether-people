<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Validator;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Scope;
use Statamic\Facades\YAML;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Enums\Rules\EntrySchemaTypeIn;
use UAMSWeb\Aether\Enums\Scopes\EntriesBySchemaType;

covers(EntrySchemaTypeIn::class, EntriesBySchemaType::class);

/**
 * The organization blueprints' `schema_object` field takes only Organization-typed schema objects
 * (UAMS-Web/aether-people#388). The `entry_schema_type_in` rule and the
 * `entries_by_schema_type_organization` scope it names are registered by `uams-web/aether-enums`
 * from 0.3.0, so these tests read the rule and scope from the shipped blueprints and run what the
 * blueprints name.
 *
 * @command  vendor/bin/pest tests/Integration/Organizations/OrganizationSchemaObjectTest.php
 */
beforeEach(function (): void {
    // This suite's application does not discover the enums add-on, so register the scope and the
    // rule as its provider does, which a host with no registration of its own relies on
    EntriesBySchemaType::register();
    Validator::extend(EntrySchemaTypeIn::NAME, static function (string $attribute, mixed $value, array $parameters, Illuminate\Validation\Validator $validator): bool {
        /** @var list<string> $parameters */
        new EntrySchemaTypeIn(...$parameters)->validate($attribute, $value, static function (string $message) use ($attribute, $validator): void {
            $validator->errors()->add($attribute, $message);
        });

        return true;
    });

    isolateStacheAndBlueprintsIn('organization-schema-object');
    Collection::make('schema_objects')->save();

    // One schema object of each shape the rule and the scope read
    roleTitleScopeUnitEntry('flat-organization', 'schema_objects', ['schema' => ['type' => 'Organization']]);
    roleTitleScopeUnitEntry('flat-descendant', 'schema_objects', ['schema' => ['type' => 'CollegeOrUniversity']]);
    roleTitleScopeUnitEntry('flat-list', 'schema_objects', ['schema' => ['type' => ['Person', 'Organization']]]);
    roleTitleScopeUnitEntry('chained-organization', 'schema_objects', ['schema_type' => ['selections' => ['Thing', 'Organization']]]);
    roleTitleScopeUnitEntry('flat-person', 'schema_objects', ['schema' => ['type' => 'Person']]);
    roleTitleScopeUnitEntry('chained-person', 'schema_objects', ['schema_type' => ['selections' => ['Thing', 'Person']]]);
    roleTitleScopeUnitEntry('no-type', 'schema_objects');
});

/**
 * The `schema_object` field config of an organization blueprint.
 *
 * @return array<string, mixed>
 */
function organizationSchemaObjectField(string $blueprint): array
{
    $parsed = mustBeStringKeyed(YAML::file(__DIR__."/../../../resources/collection-blueprints/organizations/{$blueprint}.yaml")->parse(), $blueprint);

    $find = function (mixed $node) use (&$find): ?array {
        if (! \is_array($node)) {
            return null;
        }

        if (($node['handle'] ?? null) === 'schema_object' && \is_array($node['field'] ?? null)) {
            return $node['field'];
        }

        foreach ($node as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return mustBeStringKeyed($find($parsed), "the {$blueprint} schema_object field");
}

/**
 * The messages validation reports for a selection, with the rules the blueprint names.
 *
 * @return list<string>
 */
function organizationSchemaObjectMessages(string $blueprint, mixed $selection): array
{
    $rules = mustBeArray(organizationSchemaObjectField($blueprint)['validate'] ?? null, 'the validate list');

    /** @var list<string> $messages */
    $messages = Validator::make(['schema_object' => $selection], ['schema_object' => $rules])->errors()->get('schema_object');

    return $messages;
}

/**
 * The schema object ids the blueprint's scopes offer, in a stable order.
 *
 * @return list<string>
 */
function organizationSchemaObjectOffered(string $blueprint): array
{
    $scopes = mustBeArray(organizationSchemaObjectField($blueprint)['query_scopes'] ?? null, 'the query scopes');

    $query = mustBe(EntryQueryBuilder::class, Entry::query(), 'the entry query');
    $query->where('collection', 'schema_objects');

    foreach ($scopes as $handle) {
        $handle = mustBeString($handle, 'a query scope handle');
        mustBe(EntriesBySchemaType::class, Scope::find($handle), "the {$handle} scope")->apply($query, ['queryScopes' => [$handle]]);
    }

    $ids = [];
    foreach (mustBe(IlluminateCollection::class, $query->get(), 'the offered entries') as $entry) {
        $id = mustBe(StatamicEntry::class, $entry, 'an offered entry')->id();
        $ids[] = \is_string($id) ? $id : '';
    }

    sort($ids);

    return $ids;
}

it('names the rule and the scope in both organization blueprints', function (string $blueprint): void {
    $field = organizationSchemaObjectField($blueprint);

    expect($field['validate'] ?? null)->toBe(['entry_schema_type_in:Organization'])
        ->and($field['query_scopes'] ?? null)->toBe(['entries_by_schema_type_organization']);
})->with(['organization', 'external_organization']);

it('accepts a schema object of an Organization type', function (string $blueprint, string $id): void {
    expect(organizationSchemaObjectMessages($blueprint, $id))->toBe([]);
})->with(['organization', 'external_organization'])->with(['flat-organization', 'flat-descendant', 'flat-list', 'chained-organization']);

it('refuses a schema object of another type', function (string $blueprint, string $id): void {
    expect(organizationSchemaObjectMessages($blueprint, $id))->toHaveCount(1);
})->with(['organization', 'external_organization'])->with(['flat-person', 'chained-person', 'no-type']);

it('refuses a schema object that does not exist', function (string $blueprint): void {
    expect(organizationSchemaObjectMessages($blueprint, 'missing-entry'))->toHaveCount(1);
})->with(['organization', 'external_organization']);

it('accepts a selection of an Organization-typed schema object in a list', function (): void {
    expect(organizationSchemaObjectMessages('organization', ['flat-organization']))->toBe([])
        ->and(organizationSchemaObjectMessages('organization', ['flat-person']))->toHaveCount(1);
});

it('offers only Organization-typed schema objects', function (string $blueprint): void {
    expect(organizationSchemaObjectOffered($blueprint))->toBe(['chained-organization', 'flat-descendant', 'flat-list', 'flat-organization']);
})->with(['organization', 'external_organization']);
