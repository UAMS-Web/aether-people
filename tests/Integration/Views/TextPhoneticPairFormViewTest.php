<?php

declare(strict_types=1);

use Statamic\Fields\Field;
use UAMSWeb\Aether\People\Fieldtypes\TextPhoneticPair;

/**
 * The public-form view for `text_phonetic_pair`, which the add-on supplies in the
 * `statamic` view namespace after a host's overrides (UAMS-Web/aether-people#123).
 *
 * @command  vendor/bin/pest tests/Integration/Views/TextPhoneticPairFormViewTest.php
 */

/**
 * Render a `text_phonetic_pair` field the way Statamic's form tag does.
 *
 * @param  array<string, mixed>  $config  The field's blueprint config.
 * @param  mixed  $value  The submitted or old value.
 * @param  string|null  $error  The field's validation message.
 */
function textPhoneticPairFormViewRender(array $config = [], mixed $value = null, ?string $error = null): string
{
    $field = new Field('pronounced', ['type' => 'text_phonetic_pair', ...$config]);
    $fieldtype = mustBe(TextPhoneticPair::class, $field->fieldtype(), 'fieldtype');
    /** @var view-string $view */
    $view = mustBeString($fieldtype->view(), 'view');

    return view($view, mustBeStringKeyed([
        ...$field->toArray(),
        'handle' => 'pronounced',
        'id' => 'contact_pronounced',
        'value' => $value,
        'error' => $error,
        ...$fieldtype->extraRenderableFieldData(),
    ], 'view data'))->render();
}

/**
 * The words of the label tied to an input by its `for` attribute, or null when the
 * input or its label is missing.
 *
 * @param  string  $html  The rendered field.
 * @param  string  $id  The input's id.
 */
function textPhoneticPairFormViewLabel(string $html, string $id): ?string
{
    $id = preg_quote($id, '/');

    if (preg_match('/<input\s[^>]*\bid="'.$id.'"/', $html) !== 1
        || preg_match('/<label\s[^>]*\bfor="'.$id.'"[^>]*>(.*?)<\/label>/s', $html, $match) !== 1) {
        return null;
    }

    return trim($match[1]);
}

it('renders the text_phonetic_pair field with the add-on view', function (): void {
    $fieldtype = mustBe(TextPhoneticPair::class, new Field('pronounced', ['type' => 'text_phonetic_pair'])->fieldtype(), 'fieldtype');

    expect($fieldtype->view())->toBe('statamic::forms.fields.text_phonetic_pair')
        ->and(str_replace(DIRECTORY_SEPARATOR, '/', (string) realpath(view()->getFinder()->find('statamic::forms.fields.text_phonetic_pair'))))
        ->toBe(str_replace(DIRECTORY_SEPARATOR, '/', dirname(__DIR__, 3)).'/resources/field-views/forms/fields/text_phonetic_pair.antlers.html');
});

it('renders a text and a phonetic input under the field handle', function (): void {
    $html = textPhoneticPairFormViewRender(['text_label' => 'Name', 'phonetic_label' => 'Name (IPA)']);

    expect($html)->toContain('name="pronounced[text]"')
        ->toContain('name="pronounced[phonetic_text]"')
        ->toContain('lang="ipa"')
        ->toContain('The phonetic text uses the International Phonetic Alphabet (IPA).')
        ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-text'))->toBe('Name')
        ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-phonetic'))->toBe('Name (IPA)');
});

it('labels each input with default words when the blueprint sets no label or an empty one', function (): void {
    foreach ([[], ['text_label' => '', 'phonetic_label' => '']] as $config) {
        $html = textPhoneticPairFormViewRender($config);

        expect(textPhoneticPairFormViewLabel($html, 'contact_pronounced-text'))->toBe('Text')
            ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-phonetic'))->toBe('Phonetic text');
    }
});

it('gives only the input without a label the default words', function (): void {
    $html = textPhoneticPairFormViewRender(['text_label' => 'Name']);

    expect(textPhoneticPairFormViewLabel($html, 'contact_pronounced-text'))->toBe('Name')
        ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-phonetic'))->toBe('Phonetic text');
});

it('ties both inputs to the error message', function (): void {
    $html = textPhoneticPairFormViewRender(error: 'The Text field is required.');

    // One match per input: both attributes sit inside the same tag as the input's id.
    foreach (['contact_pronounced-text', 'contact_pronounced-phonetic'] as $id) {
        expect($html)->toMatch('/<input\s[^>]*id="'.$id.'"[^>]*aria-invalid="true"\s+aria-describedby="contact_pronounced-error"/');
    }
});

it('prints no error attributes without an error', function (): void {
    expect(textPhoneticPairFormViewRender())
        ->toContain('id="contact_pronounced-text"')
        ->not->toContain('aria-invalid')
        ->not->toContain('aria-describedby');
});

it('leaves the text input out when the blueprint turns it off, and keeps the phonetic input', function (): void {
    $html = textPhoneticPairFormViewRender(['include_text' => false, 'text_label' => 'Name', 'phonetic_label' => 'Name (IPA)']);

    expect($html)->not->toContain('name="pronounced[text]"')
        ->not->toContain('for="contact_pronounced-text"')
        ->toContain('name="pronounced[phonetic_text]"')
        ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-phonetic'))->toBe('Name (IPA)');
});

it('prints only the phonetic input and its default label when the text input is off', function (): void {
    $html = textPhoneticPairFormViewRender(['include_text' => false]);

    expect(substr_count($html, '<label'))->toBe(1)
        ->and(substr_count($html, '<input'))->toBe(1)
        ->and(textPhoneticPairFormViewLabel($html, 'contact_pronounced-phonetic'))->toBe('Phonetic text');
});

it('hides the IPA note when the blueprint turns it off', function (): void {
    expect(textPhoneticPairFormViewRender(['include_phonetic_instructions' => false]))
        ->not->toContain('International Phonetic Alphabet');
});

it('escapes a submitted value in both inputs', function (): void {
    $payload = '"><img src=x onerror=alert(1)>';
    $html = textPhoneticPairFormViewRender([], ['text' => $payload, 'phonetic_text' => $payload]);

    expect($html)->not->toContain('<img src=x')
        ->toContain('value="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;"');
});
