<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

/**
 * The `organization_role` values a faculty role row's unit may have (UAMS-Web/aether-people#416).
 *
 * The `department` input of a `faculty_role_title` row offers these roles and
 * the save-time rule refuses any other, so the picker and the check read this
 * one list. The leadership row keeps its own list in {@see AcademicLeadershipUnitRoles}.
 */
final class AcademicFacultyUnitRoles
{
    /**
     * Every `organization_role` the faculty row's unit input offers.
     *
     * @var list<string>
     */
    public const array OFFERED_ROLES = [
        'college',
        'department_academic',
        'division_academic',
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
