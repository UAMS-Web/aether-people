<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use UAMSWeb\Aether\People\Rules\AcademicLeadershipUnitRule;

/**
 * The `organization_role` an academic leadership row's unit may have, by the
 * title's `object` (UAMS-Web/aether-people#399).
 *
 * The `department` input of an `academic_leadership_role` row offers every
 * academic unit, so the limit is enforced on save by
 * {@see AcademicLeadershipUnitRule}, which reads
 * this one table. An object the table does not list, and no object, take
 * {@see self::FALLBACK_ROLE}.
 */
final class AcademicLeadershipUnitRoles
{
    /**
     * Role of a unit when the title's object defines no limit of its own.
     */
    public const string FALLBACK_ROLE = 'department_academic';

    /**
     * Role a unit must have, by the `object` handles that override the fallback.
     *
     * `department`, `medical_student_clerkship` and `training` are not listed:
     * they take the fallback.
     *
     * @var array<string, string>
     */
    public const array ROLE_BY_OBJECT = [
        'division' => 'division_academic',
        'section' => 'division_academic',
        'fellowship_program' => 'program_academic_fellowship',
        'residency_program' => 'program_academic_residency',
    ];

    /**
     * Control Panel label of each role the table can name, as the `organization_role` select shows it.
     *
     * @var array<string, string>
     */
    public const array ROLE_LABELS = [
        'department_academic' => 'Department, Academic',
        'division_academic' => 'Division, Academic',
        'program_academic_fellowship' => 'Program, Academic, Fellowship',
        'program_academic_residency' => 'Program, Academic, Residency',
    ];

    /**
     * The role a unit must have for a title object.
     *
     * @param  string|null  $object  Stored `object` handle, or null when none is selected
     * @return string The required `organization_role` handle
     */
    public static function roleForObject(
        ?string $object
    ): string {
        // No object looks up a key no table row has, whatever text stands in for the empty string
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return self::ROLE_BY_OBJECT[$object ?? ''] ?? self::FALLBACK_ROLE;
    }

    /**
     * The label of a role the table names.
     *
     * @param  string  $role  `organization_role` handle
     * @return string The label shown in the Control Panel
     */
    public static function label(
        string $role
    ): string {
        return self::ROLE_LABELS[$role] ?? $role;
    }
}
