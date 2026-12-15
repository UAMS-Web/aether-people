<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

/**
 * Whether a `people` entry is part of a treatment team, held in the `treatment_team_query`
 * switch (UAMS-Web/aether-people#342, decided on UAMS-Web/aether-clinical#185 and
 * UAMS-Web/aether-clinical#186).
 *
 * The switch is general: it is not specific to one clinic, program or location. It is shown
 * under the same conditions as the other clinical fields and is off by default. An entry that
 * was never asked has no value, and counts as not on a treatment team.
 */
final class TreatmentTeam
{
    /**
     * The handle of the field.
     */
    public const string FIELD = 'treatment_team_query';

    /**
     * Whether a stored value of the field means the person is part of a treatment team.
     *
     * Only a stored `true` does; no value, `false` and anything else do not.
     *
     * @param  mixed  $value  The stored value of the field
     */
    public static function isMember(mixed $value): bool
    {
        return $value === true;
    }
}
