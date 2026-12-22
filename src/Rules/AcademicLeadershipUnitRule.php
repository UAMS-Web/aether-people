<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;
use UAMSWeb\Aether\People\Support\RoleTitleScopeUnit;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

/**
 * Refuses an academic leadership row whose linked unit does not suit the title's object (UAMS-Web/aether-people#399).
 *
 * The unit is the row's own link (the replicator set's `department`, named by
 * the blueprint's `scope_unit_row_link`) and the object is the one the title
 * selects. {@see AcademicLeadershipUnitRoles} says which `organization_role`
 * values each object takes; an object it does not list, and no object, take the
 * fallback roles (a department, a college, a campus or an academic program). A
 * row with no linked unit is not checked here, and
 * neither is a link that resolves to no entry: the `required` rule and the
 * picker own those.
 *
 * Implicit, so a title with no object is checked against the fallback.
 */
final class AcademicLeadershipUnitRule implements DataAwareRule, ValidationRule
{
    /**
     * Run the rule when the attribute is absent or empty, since no object is a case it checks.
     *
     * Laravel reads it from the rule object. A property default holds no executable line, so
     * coverage cannot attribute it to a test, and the no-object cases fail when it is false.
     */
    // @pest-mutate-ignore: TrueToFalse
    public bool $implicit = true;

    /**
     * Full request data bag, for the title and the row link.
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * Create a rule bound to the parent `role_title` path and the row link.
     *
     * @param  string  $parentFieldPath  Dotted path to the role_title value (e.g. `job_title.0.title`)
     * @param  string  $rowLinkHandle  Sibling field in the same row that links the unit
     */
    public function __construct(private readonly string $parentFieldPath, private readonly string $rowLinkHandle) {}

    /**
     * Receive the full validation data bag for `DataAwareRule`.
     *
     * @param  array<string, mixed>  $data  Request data including the parent field
     */
    public function setData(
        array $data
    ): static {
        // Store the bag so `validate()` can read the title and the row link
        $this->data = $data;

        return $this;
    }

    /**
     * Validate the row's linked unit against the title's object.
     *
     * @param  string  $attribute  Dotted validation attribute path
     * @param  mixed  $value  Posted object (unused: the title is read whole, as the composer reads it)
     */
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        $id = RoleTitleScopeUnit::normalizeId(Arr::get($this->data, $this->rowLinkPath()));

        // Nothing linked: `required` decides whether that is allowed
        // `Entry::find(null)` finds nothing either, so the next check would end the same way
        // @pest-mutate-ignore: RemoveEarlyReturn
        if ($id === null) {
            return;
        }

        $unit = EntryFacade::find($id);

        // A link that resolves to no entry is the picker's to prevent, not a role mismatch
        if (! $unit instanceof Entry) {
            return;
        }

        $allowed = AcademicLeadershipUnitRoles::rolesForObject($this->selectedObject());

        // Equivalent: every role handle is a non-numeric string, so a loose in_array() matches as the strict one does
        // @pest-mutate-ignore: TrueToFalse
        if (! \in_array($unit->value('organization_role'), $allowed, true)) {
            $fail('aether-people::fieldtypes.role_title.validation.unit_role_for_object')->translate([
                'roles' => \implode(', ', \array_map(AcademicLeadershipUnitRoles::label(...), $allowed)),
            ]);
        }
    }

    /**
     * The object the title selects, read the way the composer reads it, or null.
     *
     * @return string|null Trimmed object handle, or null when none composes
     */
    private function selectedObject(): ?string
    {
        $title = Arr::get($this->data, $this->parentFieldPath);

        if (! RoleTitleValue::objectSelected($title) || ! \is_array($title)) {
            return null;
        }

        $object = $title['object'] ?? null;

        return \is_string($object) ? \trim($object) : null;
    }

    /**
     * Dotted path of the row link, beside the title.
     *
     * @return string Path such as `job_title.0.department`
     */
    private function rowLinkPath(): string
    {
        $lastDot = \strrpos($this->parentFieldPath, '.');
        $rowPath = $lastDot === false ? '' : \substr($this->parentFieldPath, 0, $lastDot).'.';

        return $rowPath.$this->rowLinkHandle;
    }
}
