<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\UpdateScripts;

use Statamic\UpdateScripts\UpdateScript;
use UAMSWeb\Aether\People\Support\NameFieldMover;

/**
 * Moves each person's nickname, pronunciation and display format into their name field (UAMS-Web/aether-people#601).
 *
 * Statamic finds the script in this folder by itself and runs it with `php please updates:run`, which
 * `statamic:up` also calls after an update. It is safe to run again: a person with none of the three fields is
 * left as they are, so a second run changes nothing. `php please people:move-name-fields --dry-run` lists what it would change.
 */
final class MoveNameFieldsIntoPersonName extends UpdateScript
{
    /**
     * Run on every update, since the script finds its own work: no person holds a separate field once it has run.
     *
     * @param  string  $newVersion  The version being updated to
     * @param  string  $oldVersion  The version being updated from
     */
    #[\Override]
    public function shouldUpdate($newVersion, $oldVersion): bool
    {
        return true;
    }

    /**
     * Fold the separate fields of every person into their name.
     */
    #[\Override]
    public function update(): void
    {
        (new NameFieldMover)->move(false);
    }
}
