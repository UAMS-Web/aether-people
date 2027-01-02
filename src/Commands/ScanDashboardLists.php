<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\People\Dashboard\DashboardScans;

/**
 * Makes the results the two people dashboard widgets show (UAMS-Web/aether-people#543).
 *
 * The add-on schedules it; run it by hand to refresh the lists at once. It reads every `people`
 * entry, so it belongs in a console process, not in a page request.
 *
 * @command  php artisan people:scan-dashboard-lists
 */
#[Description('Scan people for the Potential Duplicate People and Gender Overrides to Review dashboard widgets')]
#[Signature('people:scan-dashboard-lists')]
class ScanDashboardLists extends Command
{
    /**
     * Run both scans and say how many each found.
     *
     * @param  DashboardScans  $scans  The scans and their saved results
     */
    public function handle(DashboardScans $scans): int
    {
        $this->info(\sprintf('Duplicate people: %d cluster(s) saved.', $scans->scanDuplicates()));
        $this->info(\sprintf('Gender overrides to review: %d person(s) saved.', $scans->scanGenderOverrides()));

        return self::SUCCESS;
    }
}
