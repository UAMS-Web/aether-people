<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\People\Support\ResidentAcademicUnitRoles;
use UAMSWeb\Aether\People\Support\RoleTitleScopeUnit;

/**
 * Refuses a resident's academic department whose role is not one of the offered roles (UAMS-Web/aether-people#417).
 *
 * The blueprint's `resident_academic_department` field names it as
 * `resident_academic_unit`. A value that is empty, or that resolves to no
 * entry, is not checked here: the picker owns those.
 */
final class ResidentAcademicUnitRule implements ValidationRule
{
    /**
     * Validate the linked unit against the offered roles.
     *
     * @param  string  $attribute  Dotted validation attribute path
     * @param  mixed  $value  A unit id or the single-item list the picker posts
     * @param  Closure  $fail  Adds a validation error message
     */
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        $id = RoleTitleScopeUnit::normalizeId($value);

        // Nothing selected: the field's own rules decide whether that is allowed
        // Equivalent without the return: find(null) resolves to no entry, which returns below
        // @pest-mutate-ignore: RemoveEarlyReturn
        if ($id === null) {
            return;
        }

        $unit = EntryFacade::find($id);

        // A link that resolves to no entry is the picker's to prevent, not a role mismatch
        if (! $unit instanceof Entry) {
            return;
        }

        // Equivalent: every role handle is a non-numeric string, so a loose in_array() matches as the strict one does
        // @pest-mutate-ignore: TrueToFalse
        if (! \in_array($unit->value('organization_role'), ResidentAcademicUnitRoles::OFFERED_ROLES, true)) {
            $fail(__('aether-people::validation.resident_academic_unit', [
                'roles' => ResidentAcademicUnitRoles::labels(),
            ]));
        }
    }
}
