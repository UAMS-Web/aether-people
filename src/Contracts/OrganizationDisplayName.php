<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Contracts;

use Statamic\Entries\Entry;

/**
 * The public name of an organizational unit.
 *
 * A `role_title` scope that links a unit composes the unit's name into the title. The unit's
 * own `formal_name` is read here; where it has none, the name the add-on publishes for the unit
 * (its public label, which may inherit from an ancestor) comes from this contract.
 *
 * The add-on owns the `organizations` collection and binds `OrganizationPublicLabelService` to this contract
 * itself (UAMS-Web/aether-people#183), so a host binds nothing.
 */
interface OrganizationDisplayName
{
    /**
     * The unit's public name, or null when it has none.
     *
     * @param  Entry  $entry  The organizational unit entry
     * @return string|null The public name, or null
     */
    public function displayName(Entry $entry): ?string;
}
