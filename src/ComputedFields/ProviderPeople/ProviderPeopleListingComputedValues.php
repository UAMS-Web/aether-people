<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\ComputedFields\ProviderPeople;

use Carbon\Carbon;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * Computed-field logic for people listings: separation flags and searchability.
 */
class ProviderPeopleListingComputedValues
{
    /**
     * Whether the entry should be auto-unpublished after a separation end date in the
     * past.
     *
     * @param  Entry  $entry  Provider or people entry with separation fields
     * @return bool True when separated with an end date before today
     */
    public function computeSeparatedUnpublishQuery(
        Entry $entry
    ): bool {
        // Get the separated flag from the entry
        $separated = $entry->get(
            'clinical_separated_query',
            false
        );

        // Get the separated end date from the entry
        /** @var \DateTimeInterface|string|int|float|null $endDate */
        $endDate = $entry->get('separated_end_date');

        // ---
        // Return early if the separated flag is not true or the separated end date is not
        // set
        // ---
        if (
            ! $separated
            || ! $endDate
        ) {
            return false;
        }

        // Get the current date
        $currentDate = Carbon::today();

        // Parse the separated end date
        $end = Carbon::parse($endDate);

        // Return true if the separated end date is before the current date
        return $end->lt($currentDate);
    }

    /**
     * Whether the entry should appear in front-end search (not hidden, not
     * actively separated, and at the Full visibility level).
     *
     * @param  Entry  $entry  Provider or people entry
     * @return bool False when separated in range, when `hidden` is true, or below Full visibility
     */
    public function computeSearchable(
        Entry $entry
    ): bool {
        // Get the separated active flag from the entry
        $separatedActive = $this->isSeparatedActive($entry);

        // Get the hidden flag from the entry (excluded from provider list)
        $hidden = $entry->get(
            'hidden_from_provider_list_query',
            false
        );

        // ---
        // Return true if the separated active flag is not true and the hidden flag is not
        // true and the person's visibility level lets machine-readable output point at a
        // profile (only Full does)
        // ---
        return ! $separatedActive
            && ! $hidden
            && PersonVisibility::for($entry)->isMachineReadable();
    }

    /**
     * Whether the entry is in an active separation window for a published entry.
     *
     * @param  Entry  $entry  Provider or people entry
     * @return bool True when separated, dates bracket today, and status is published
     */
    public function isSeparatedActive(
        Entry $entry
    ): bool {
        // Get the separated flag from the entry
        $separated = $entry->get(
            'clinical_separated_query',
            false
        );

        // Get the separated start date from the entry
        /** @var \DateTimeInterface|string|int|float|null $startDate */
        $startDate = $entry->get('separated_start_date');

        // Get the separated end date from the entry
        /** @var \DateTimeInterface|string|int|float|null $endDate */
        $endDate = $entry->get('separated_end_date');

        // Get the status from the entry
        $status = $entry->status();

        // ---
        // Return early if the separated flag is not true or the separated start date is
        // not set or the separated end date is not set or the status is not published
        // ---
        if (
            ! $separated
            || ! $startDate
            || ! $endDate
            || $status !== 'published'
        ) {
            return false;
        }

        // Get the current date
        $currentDate = Carbon::today();

        // Parse the separated start date
        $start = Carbon::parse($startDate);

        // Parse the separated end date
        $end = Carbon::parse($endDate);

        // ---
        // Return true if the separated start date is less than or equal to the current
        // date and the separated end date is greater than or equal to the current date
        // ---
        return $start->lte($currentDate) && $end->gte($currentDate);
    }
}
