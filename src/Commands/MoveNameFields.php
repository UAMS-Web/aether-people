<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\People\Support\NameFieldMover;

/**
 * Moves each person's nickname, pronunciation and display format into their name field (UAMS-Web/aether-people#601).
 *
 * The same move the `MoveNameFieldsIntoPersonName` update script runs. It can be run again: a person with none of
 * the three fields is left alone. A person who holds one and has no name to move it into is listed and left as it
 * is. The command writes nothing under `--dry-run`, and lists the people it would change.
 *
 * @command  php artisan people:move-name-fields --dry-run
 */
#[Description("Move each person's nickname, pronunciation and display format into their name field")]
#[Signature('people:move-name-fields {--dry-run : List the people that would change and write nothing}')]
class MoveNameFields extends Command
{
    /**
     * Move the fields and report what changed.
     *
     * @param  NameFieldMover  $mover  The move shared with the update script
     */
    public function handle(NameFieldMover $mover): int
    {
        // A flag option is already a boolean, so the cast only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveBooleanCast
        $dryRun = (bool) $this->option('dry-run');

        $result = $mover->move($dryRun);

        foreach ($result['moved'] as $id) {
            $this->line(($dryRun ? 'Would move: ' : 'Moved: ').$id);
        }

        foreach ($result['unmoved'] as $id) {
            $this->warn('Has no name to move its fields into, left as it is: '.$id);
        }

        $this->info(\sprintf(
            '%s %d %s; %d left as they are.',
            $dryRun ? 'Would move' : 'Moved',
            \count($result['moved']),
            \count($result['moved']) === 1 ? 'person' : 'people',
            \count($result['unmoved'])
        ));

        return self::SUCCESS;
    }
}
