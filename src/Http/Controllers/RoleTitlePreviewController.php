<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Statamic\Fields\Field;
use Statamic\Http\Controllers\CP\CpController;
use UAMSWeb\Aether\People\Fieldtypes\RoleTitle;

/**
 * Composes the title a Role/Title value shows on the public profile, for the collapsed set in the entry editor
 * (UAMS-Web/aether-people#550).
 *
 * The words come from the same code that composes the saved title, so the preview cannot drift from the page. The
 * value is read, never saved.
 */
class RoleTitlePreviewController extends CpController
{
    /**
     * Compose the title for the posted value.
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{value: array<string, mixed>} $validated */
        $validated = $request->validate(['value' => ['required', 'array']]);

        $fieldtype = new RoleTitle;
        $fieldtype->setField(new Field('title', ['type' => 'role_title']));

        $title = $fieldtype->preProcess($validated['value'])['value'];

        // preProcess() always answers a string `value`, so the fallback only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return response()->json(['title' => \is_string($title) ? $title : '']);
    }
}
