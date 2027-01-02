<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Facades\User;
use UAMSWeb\Aether\People\Duplicates\NotDuplicateMarks;

/**
 * Marks groups of people as different people from a file of entry ids (UAMS-Web/aether-people#548).
 *
 * Each line of the file is one group: the entry ids of the people, separated by commas or spaces. Every pair among
 * a group is marked, with the same rules as the Control Panel: a pair marked already is left alone, and each mark
 * records who made it and when. A blank line, or one that starts with `#`, is skipped. An id that is not a person is
 * reported and the rest of its group is still marked. The command writes nothing under `--dry-run`.
 *
 * @command  php artisan people:mark-not-duplicates groups.txt --dry-run
 */
#[Description('Mark groups of people, one group of entry ids per line of a file, as different people')]
#[Signature('people:mark-not-duplicates {file : A file with one group of entry ids per line} {--dry-run : Report what would be marked and write nothing} {--by= : The id or email of the user to record as having marked the pairs}')]
class MarkNotDuplicates extends Command
{
    /**
     * Mark every pair among each group in the file.
     *
     * @param  NotDuplicateMarks  $marks  The store of marks
     */
    public function handle(NotDuplicateMarks $marks): int
    {
        $file = $this->argument('file');
        $lines = \is_string($file) && is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;

        if ($lines === false) {
            // The file argument is required, so it is always text and the fallback only narrows the type.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            $this->error(\sprintf('The file "%s" cannot be read.', \is_string($file) ? $file : ''));

            return self::FAILURE;
        }

        $by = $this->option('by');
        $userId = null;

        if (\is_string($by) && $by !== '') {
            $user = User::find($by) ?? User::findByEmail($by);

            if ($user === null) {
                $this->error(\sprintf('No user has the id or email "%s".', $by));

                return self::FAILURE;
            }

            $userId = NotDuplicateMarks::userIdOf($user);
        }

        // A flag option is already a boolean, so the cast only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveBooleanCast
        $dryRun = (bool) $this->option('dry-run');
        $marked = 0;
        $already = 0;
        $unknown = 0;

        foreach ($lines as $number => $line) {
            $line = trim($line);

            // A blank line splits into no id, so skipping it early changes nothing but the work.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // The ids are only read in order below, so their keys do not matter.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: UnwrapArrayValues
            $ids = array_values(array_unique(array_filter(preg_split('/[\s,]+/', $line) ?: [], static fn (string $id): bool => $id !== '')));
            $known = [];

            foreach ($ids as $id) {
                if ($marks->knows($id)) {
                    $known[] = $id;
                } else {
                    $this->warn(\sprintf('Line %d: "%s" is not a person, so it is skipped.', $number + 1, $id));
                    $unknown++;
                }
            }

            foreach ($known as $position => $id) {
                foreach (\array_slice($known, $position + 1) as $other) {
                    if (! $marks->wouldMark($id, $other)) {
                        $already++;

                        continue;
                    }

                    if (! $dryRun) {
                        $marks->mark($id, $other, $userId);
                    }

                    $marked++;
                }
            }
        }

        $this->info(\sprintf(
            '%s %d pair(s); %d already marked; %d id(s) not a person.',
            $dryRun ? 'Would mark' : 'Marked',
            $marked,
            $already,
            $unknown,
        ));

        return $unknown === 0 ? self::SUCCESS : self::FAILURE;
    }
}
