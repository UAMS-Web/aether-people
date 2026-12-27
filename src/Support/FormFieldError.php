<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\ViewErrorBag;
use Statamic\Contracts\Forms\Form;
use Statamic\Fields\Field;

/**
 * The error message of a public-form field that is made of several inputs.
 *
 * Such a field validates its inputs under keys like `name.text`, while Statamic's form tag looks for a
 * message under the field's own handle only, so the page would refuse the form without saying why
 * (UAMS-Web/aether-people#497).
 */
final class FormFieldError
{
    /**
     * The `error` to add to a field's view data, or nothing when Statamic finds one itself or there is none.
     *
     * A fieldtype merges this into `extraRenderableFieldData()`, which Statamic applies after its own `error`.
     *
     * @param  Field|null  $field  The field being rendered.
     * @return array{error?: string}
     */
    public static function viewData(?Field $field): array
    {
        $form = $field?->form();
        $errors = session('errors');

        if (! $form instanceof Form || ! $errors instanceof ViewErrorBag) {
            return [];
        }

        /** @var string $formHandle */
        $formHandle = $form->handle();
        /** @var string $handle */
        $handle = $field->handle();

        // The form tag keeps each form's messages in a bag of its own
        $bag = $errors->getBag('form.'.$formHandle);

        if ($bag->has($handle)) {
            return [];
        }

        $message = $bag->first($handle.'.*');

        return $message === '' ? [] : ['error' => $message];
    }
}
