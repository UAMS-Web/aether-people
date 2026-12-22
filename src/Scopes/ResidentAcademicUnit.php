<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Scopes;

use Statamic\Query\Builder;
use Statamic\Query\Scopes\Scope;
use UAMSWeb\Aether\People\Support\ResidentAcademicUnitRoles;

/**
 * Query scope limiting the units a resident's academic department input offers (UAMS-Web/aether-people#417).
 *
 * Offers the organizations whose `organization_role` is one of
 * {@see ResidentAcademicUnitRoles::OFFERED_ROLES}, the same set the save-time
 * rule accepts. The fellow's department input keeps the host's role scopes.
 */
class ResidentAcademicUnit extends Scope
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
            ResidentAcademicUnitRoles::OFFERED_ROLES
        );
    }
}
