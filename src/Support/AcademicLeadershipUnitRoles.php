<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use UAMSWeb\Aether\People\Rules\AcademicLeadershipUnitRule;

/**
 * The `organization_role` an academic leadership row's unit may have, by the
 * title's `object` (UAMS-Web/aether-people#399, #415).
 *
 * The `department` input of an `academic_leadership_role` row offers the roles
 * in {@see self::OFFERED_ROLES}, and the limit by object is enforced on save by
 * {@see AcademicLeadershipUnitRule}, which reads this one table. An object that
 * selects a unit (a division, a section, a fellowship or a residency program)
 * takes exactly one role. An object the table does not list, and no object, take
 * {@see self::FALLBACK_ROLES}: no object selects a college, a campus or a
 * program, so a title that names none of the four objects may sit on any of them.
 */
final class AcademicLeadershipUnitRoles
{
    /**
     * Roles of a unit when the title's object defines no limit of its own.
     *
     * @var list<string>
     */
    public const array FALLBACK_ROLES = [
        'department_academic',
        'college',
        'campus',
        'program_academic',
        'program_academic_degree',
    ];

    /**
     * Every `organization_role` the leadership row's unit input offers (UAMS-Web/aether-people#415).
     *
     * @var list<string>
     */
    public const array OFFERED_ROLES = [
        'college',
        'department_academic',
        'division_academic',
        'program_academic',
        'program_academic_degree',
        'program_academic_fellowship',
        'program_academic_residency',
        'campus',
    ];

    /**
     * Role a unit must have, by the `object` handles that override the fallback.
     *
     * `department`, `medical_student_clerkship` and `training` are not listed:
     * they take the fallback roles.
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
        'college' => 'College',
        'campus' => 'Campus',
        'program_academic' => 'Program, Academic',
        'program_academic_degree' => 'Program, Academic, Degree',
        'department_academic' => 'Department, Academic',
        'division_academic' => 'Division, Academic',
        'program_academic_fellowship' => 'Program, Academic, Fellowship',
        'program_academic_residency' => 'Program, Academic, Residency',
    ];

    /**
     * The roles a unit may have for a title object.
     *
     * @param  string|null  $object  Stored `object` handle, or null when none is selected
     * @return list<string> The allowed `organization_role` handles
     */
    public static function rolesForObject(
        ?string $object
    ): array {
        // No object looks up a key no table row has, whatever text stands in for the empty string
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $role = self::ROLE_BY_OBJECT[$object ?? ''] ?? null;

        return $role === null ? self::FALLBACK_ROLES : [$role];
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
