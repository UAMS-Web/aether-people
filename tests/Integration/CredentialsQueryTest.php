<?php

declare(strict_types=1);

use Illuminate\Support\Collection as LaravelCollection;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TermsSearchIndex;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\TrueFalse;

/**
 * A person can record holding no credentials (UAMS-Web/uams-statamic#271).
 *
 * The Control Panel leaves a field its condition hides out of the request, so an answer of no is sent
 * without `credentials`. The tests send what it sends, through the shipped fields' own rules.
 *
 * @command  vendor/bin/pest tests/Integration/CredentialsQueryTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

    // Both fieldtypes are from aether-fieldtypes, whose provider the test app does not boot
    TrueFalse::register();
    TermsSearchIndex::register();

    Collection::make('people')->save();
});

/**
 * One field of the shipped `person` blueprint.
 *
 * @param  string  $handle  The field's handle.
 */
function credentialsPersonField(string $handle): Field
{
    $blueprint = mustBe(StatamicBlueprint::class, Collection::findByHandle('people')?->entryBlueprint('person'), 'the person blueprint');

    return mustBe(Field::class, $blueprint->field($handle), $handle);
}

/**
 * The question and the credentials, holding what the Control Panel sent.
 *
 * @param  array<string, mixed>  $sent  The request's values.
 */
function credentialsFields(array $sent): Fields
{
    return mustBe(Fields::class, Blueprint::makeFromFields([
        'credentials_query' => credentialsPersonField('credentials_query')->config(),
        'credentials' => credentialsPersonField('credentials')->config(),
    ])->fields()->addValues($sent), 'the credentials fields');
}

/**
 * The handles a save is refused for.
 *
 * @param  array<string, mixed>  $sent  The request's values.
 * @return list<int|string> The handles.
 */
function credentialsRefused(array $sent): array
{
    try {
        mustBe(Validator::class, credentialsFields($sent)->validator(), 'the credentials validator')->validate();
    } catch (ValidationException $validationException) {
        return array_keys($validationException->errors());
    }

    return [];
}

it('asks whether the person holds credentials, and shows them only when the answer is yes', function (): void {
    expect(credentialsPersonField('credentials_query')->display())->toBe('Does this person hold any credentials?')
        ->and(credentialsPersonField('credentials_query')->type())->toBe('true_false')
        ->and(credentialsPersonField('credentials_query')->defaultValue())->toBeNull()
        ->and(credentialsPersonField('credentials')->conditions())->toBe(['if' => ['credentials_query' => 'equals true']]);
});

it('saves an answer of no, which stores no credentials', function (): void {
    $sent = ['credentials_query' => false];
    $processed = mustBe(Fields::class, credentialsFields($sent)->process(), 'the processed fields');
    $values = mustBe(LaravelCollection::class, $processed->values(), 'the processed values');

    expect(credentialsRefused($sent))->toBe([])
        ->and($values->get('credentials_query'))->toBeFalse()
        ->and($values->get('credentials'))->toBeEmpty();
});

it('requires a credential when the answer is yes', function (): void {
    expect(credentialsRefused(['credentials_query' => true, 'credentials' => []]))->toBe(['credentials'])
        ->and(credentialsRefused(['credentials_query' => true, 'credentials' => ['credentials::md']]))->toBe([]);
});

it('refuses to save the question unanswered', function (): void {
    expect(credentialsRefused(['credentials_query' => null]))->toBe(['credentials_query']);
});
