<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\People\Support\AcademicLeadershipUnitRoles;

/**
 * Query scope limiting the units an academic leadership row's `department` input offers (UAMS-Web/aether-people#415).
 *
 * Offers the organizations whose `organization_role` is one of
 * {@see AcademicLeadershipUnitRoles::OFFERED_ROLES}, the same set the save-time
 * rule accepts. The faculty row keeps the host's shared `organization_role`
 * scope, so this scope exists only to give the leadership row its own list.
 */
class AcademicLeadershipUnit extends Scope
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
            AcademicLeadershipUnitRoles::OFFERED_ROLES
        );
    }
}
