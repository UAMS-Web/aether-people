<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\People\Support\AcademicFacultyUnitRoles;

/**
 * Query scope limiting the units a faculty role row's `department` input offers (UAMS-Web/aether-people#416).
 *
 * Offers the organizations whose `organization_role` is one of
 * {@see AcademicFacultyUnitRoles::OFFERED_ROLES}, the same set the save-time
 * rule accepts. The leadership row has its own scope, so neither row's list
 * moves with the other's.
 */
class AcademicFacultyUnit extends Scope
{
    /**
     * Narrow the query to the offered roles.
     *
     * @param  Builder  $query  Entry query builder
     * @param  array<string, mixed>  $values  Request values (unused: the list is fixed)
     */
    public function apply(
        $query,
        $values
    ): void {
        $query->whereIn(
            'organization_role',
            AcademicFacultyUnitRoles::OFFERED_ROLES
        );
    }
}
