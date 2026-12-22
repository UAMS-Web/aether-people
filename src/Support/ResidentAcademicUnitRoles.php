<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

/**
 * The `organization_role` values a resident's academic department may have (UAMS-Web/aether-people#417).
 *
 * The `resident_academic_department` input offers these roles and the save-time
 * rule refuses any other, so the picker and the check read this one list. The
 * fellow's department keeps the department and division scopes it had.
 */
final class ResidentAcademicUnitRoles
{
    /**
     * Every `organization_role` the resident's department input offers.
     *
     * @var list<string>
     */
    public const array OFFERED_ROLES = [
        'department_academic',
        'division_academic',
        'program_academic_residency',
        'campus',
    ];

    /**
     * The roles as labels, in list order, for the validation message.
     *
     * @return string Labels joined with a comma and a space
     */
    public static function labels(): string
    {
        return \implode(', ', \array_map(AcademicLeadershipUnitRoles::label(...), self::OFFERED_ROLES));
    }
}
