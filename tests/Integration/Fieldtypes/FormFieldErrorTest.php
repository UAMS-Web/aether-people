<?php

declare(strict_types=1);

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Statamic\Facades\Form;
use Statamic\Fields\Field;
use Statamic\Forms\Form as FormInstance;
use Statamic\Tags\Concerns\RendersForms;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;
use UAMSWeb\Aether\People\Fieldtypes\TextPhoneticPair;
use UAMSWeb\Aether\People\Support\FormFieldError;

covers(FormFieldError::class, PersonName::class, TextPhoneticPair::class);

/**
 * The message of a public-form field made of several inputs, read through the trait Statamic's own form tag
 * builds a field's view data with (UAMS-Web/aether-people#497).
 *
 * @command  vendor/bin/pest tests/Integration/Fieldtypes/FormFieldErrorTest.php
 */

/**
 * The view data Statamic builds for a field of the form `contact` after a refused submission.
 *
 * @param  string  $type  The fieldtype's handle.
 * @param  array<string, list<string>>  $messages  The messages by key.
 * @param  string  $bag  The error bag that holds them.
 * @return array<array-key, mixed>
 */
function formFieldErrorViewData(string $type, array $messages, string $bag = 'form.contact', bool $inForm = true): array
{
    request()->setLaravelSession(mustBe(Session::class, session()->driver(), 'the session'));
    session()->put('errors', new ViewErrorBag()->put($bag, new MessageBag($messages)));

    $field = new Field('pronounced', ['type' => $type]);

    if ($inForm) {
        $field->setForm(mustBe(FormInstance::class, Form::make('contact'), 'the form'));
    }

    $tag = new class
    {
        use RendersForms;

        /**
         * @return array<array-key, mixed>
         */
        public function viewData(Field $field, string $bag): array
        {
            return $this->getRenderableField($field, $bag);
        }
    };

    return $tag->viewData($field, 'form.contact');
}

it('gives the view the message of one of its inputs', function (string $type, string $input): void {
    expect(formFieldErrorViewData($type, ['pronounced.'.$input => ['This part is required.']])['error'])->toBe('This part is required.');
})->with([
    'the text of a phonetic pair' => ['text_phonetic_pair', 'text'],
    'the phonetic text of a pair' => ['text_phonetic_pair', 'phonetic_text'],
    'a part of a name' => ['person_name', 'last_name.text'],
]);

it('leaves a message under the handle of the field as it is', function (string $type): void {
    expect(formFieldErrorViewData($type, ['pronounced.text' => ['A part.'], 'pronounced' => ['The field.']])['error'])->toBe('The field.');
})->with(['text_phonetic_pair', 'person_name']);

it('gives no message where the field has none', function (string $type, ?string $key, string $bag, bool $inForm): void {
    expect(formFieldErrorViewData($type, $key === null ? [] : [$key => ['A message.']], $bag, $inForm)['error'])->toBeNull();
})->with(['text_phonetic_pair', 'person_name'])->with([
    'no message at all' => [null, 'form.contact', true],
    'another field, whose handle starts the same' => ['pronounced_other.text', 'form.contact', true],
    'another form' => ['pronounced.text', 'form.other', true],
    'a field outside a form' => ['pronounced.text', 'form.contact', false],
]);

it('adds nothing before a form was submitted', function (): void {
    session()->forget('errors');
    $field = new Field('pronounced', ['type' => 'text_phonetic_pair']);
    $field->setForm(mustBe(FormInstance::class, Form::make('contact'), 'the form'));

    expect(FormFieldError::viewData($field))->toBe([])
        ->and(FormFieldError::viewData(null))->toBe([]);
});

it('marks both inputs of the phonetic pair and names the message', function (): void {
    $data = formFieldErrorViewData('text_phonetic_pair', ['pronounced.text' => ['This part is required.']]);
    /** @var view-string $view */
    $view = 'statamic::forms.fields.text_phonetic_pair';
    $html = view($view, mustBeStringKeyed($data, 'view data'))->render();

    expect(substr_count($html, 'aria-invalid="true"'))->toBe(2)
        ->and($html)->toContain('aria-describedby="'.mustBeString($data['id'], 'id').'-error"');
});
