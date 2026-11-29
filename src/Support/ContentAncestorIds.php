<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry as EntryFacade;

/**
 * Collects ancestor entry IDs, walking Statamic parent links with cycle, self-parent, and hop-cap guards.
 *
 * A copy of the entry walk of the site's `ContentAncestorIds`, which an organization's public label needs
 * (UAMS-Web/aether-people#183). The term walk stays with the site.
 */
final class ContentAncestorIds
{
    /**
     * Maximum parent hops per walk (structure max depth can be unlimited).
     *
     * Hard cap to bound work and stack safety on corrupt trees.
     */
    private const int MAX_ANCESTOR_HOPS = 500;

    /**
     * Build ordered ancestor entry IDs (immediate parent first) for a structure
     * entry.
     *
     * @param  int|string  $entryId  Statamic entry id
     * @param  int|null  $maxHopsOverride  Hop cap for tests; null uses default
     * @return list<int|string>
     */
    public static function forEntry(
        int|string $entryId,
        ?int $maxHopsOverride = null
    ): array {
        // Resolve the starting entry or fail like the legacy helper
        $resolvedEntry = EntryFacade::findOrFail($entryId);

        // Narrow to the concrete entry type so structure parent() is analyzable
        // The assertion only narrows the type for static analysis and is compiled out where
        // `zend.assertions` is off, so no test can observe a change to it.
        // @pest-mutate-ignore: InstanceOfToTrue
        // @pest-mutate-ignore: InstanceOfToFalse
        // @pest-mutate-ignore: RemoveFunctionCall
        \assert($resolvedEntry instanceof StatamicEntry);

        // Initialize the walk cursor on the concrete entry
        $entry = $resolvedEntry;

        // Initialize the ordered list of ancestor ids
        $ancestorIds = [];

        // Initialize the set of ids already appended
        $seenAncestorKeys = [];

        // Resolve the hop cap (tests may pass a smaller override)
        $maxHops = $maxHopsOverride ?? self::MAX_ANCESTOR_HOPS;

        // Track how many parent links were successfully followed
        $hopsUsed = 0;

        // Walk parents until root, missing entry, abnormal stop, or hop cap
        while (true) {
            // ---
            // Stop when the hop cap is reached before another parent follow
            // ---

            // Check if the hop cap has been reached
            if ($hopsUsed >= $maxHops) {
                // Narrow the parent page to the concrete entry type or null
                /** @var Entry|null $parentPageEntry */
                $parentPageEntry = $entry->parent();

                // Resolve whether another parent still exists past the cap
                $parentPastCap = $parentPageEntry?->id();

                // Log only when the chain would continue past the cap
                if ($parentPastCap !== null && $parentPastCap !== '') {
                    // Narrow the current entry id to a scalar for interpolation
                    $currentEntryId = $entry->id();
                    // The assertion only narrows the type for static analysis and is compiled out where
                    // `zend.assertions` is off, so no test can observe a change to it.
                    // @pest-mutate-ignore: IdenticalToNotIdentical
                    // @pest-mutate-ignore: BooleanOrToBooleanAnd
                    // @pest-mutate-ignore: RemoveFunctionCall
                    \assert(is_scalar($currentEntryId) || $currentEntryId === null);

                    Log::warning(
                        'Ancestor walk stopped: hop cap reached for entry chain.',
                        [
                            'entry_id' => (string) $currentEntryId,
                            'reason' => 'hop_limit',
                            'max_hops' => $maxHops,
                        ]
                    );
                }

                // Return the ordered list of ancestor ids
                return $ancestorIds;
            }

            // Narrow the parent page to the concrete entry type or null
            /** @var Entry|null $parentPage */
            $parentPage = $entry->parent();

            // Resolve the parent page id from the structure tree
            /** @var int|string|null $parentId */
            $parentId = $parentPage?->id();

            // ---
            // Stop when there is no parent (reached root)
            // ---

            // Check if there is no parent (reached root)
            if (
                $parentId === null
                || $parentId === ''
            ) {
                // Return the ordered list of ancestor ids
                return $ancestorIds;
            }

            // Convert the parent id to a string for map keys and comparisons
            $parentKey = (string) $parentId;

            // Narrow the current entry id to a scalar for string conversion
            $currentEntryId = $entry->id();
            // The assertion only narrows the type for static analysis and is compiled out where
            // `zend.assertions` is off, so no test can observe a change to it.
            // @pest-mutate-ignore: IdenticalToNotIdentical
            // @pest-mutate-ignore: BooleanOrToBooleanAnd
            // @pest-mutate-ignore: RemoveFunctionCall
            \assert(is_scalar($currentEntryId) || $currentEntryId === null);

            // Convert the entry id to a string for map keys and comparisons
            $currentKey = (string) $currentEntryId;

            // ---
            // Stop when the entry is its own parent (corrupt tree)
            // ---

            // Check if the entry is its own parent (corrupt tree)
            if ($parentKey === $currentKey) {
                // Log a warning when the entry is its own parent (corrupt tree)
                Log::warning(
                    'Ancestor walk stopped: entry parent points to self.',
                    [
                        'entry_id' => $currentKey,
                        'reason' => 'self_parent',
                    ]
                );

                // Return the ordered list of ancestor ids
                return $ancestorIds;
            }

            // ---
            // Stop when the parent was already collected (cycle)
            // ---

            // Check if the parent was already collected (cycle); the stored flag is
            // read rather than isset(), which is true for a stored false as well
            if ($seenAncestorKeys[$parentKey] ?? false) {
                // Log a warning when the parent was already collected (cycle)
                Log::warning(
                    'Ancestor walk stopped: cycle in entry parent chain.',
                    [
                        'entry_id' => $currentKey,
                        'parent_id' => $parentKey,
                        'reason' => 'cycle',
                    ]
                );

                // Return the ordered list of ancestor ids
                return $ancestorIds;
            }

            // Record the parent id as seen
            $seenAncestorKeys[$parentKey] = true;

            // Append the parent id to the ordered list of ancestor ids
            $ancestorIds[] = $parentId;

            // Load the parent entry for the next hop (missing entry ends walk); the
            // app repository's find() returns the concrete entry, which the facade's
            // contract-typed docblock does not say
            /** @var StatamicEntry|null $nextEntry */
            $nextEntry = EntryFacade::find($parentId);

            // ---
            // Stop when the parent entry cannot be loaded
            // ---

            // Check if the parent entry cannot be loaded
            if ($nextEntry === null) {
                // Return the ordered list of ancestor ids
                return $ancestorIds;
            }

            // Advance the cursor to the parent entry
            $entry = $nextEntry;

            // Increment the hop count
            $hopsUsed++;
        }
    }
}
