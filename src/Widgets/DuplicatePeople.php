<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Widgets;

use Illuminate\View\View;
use Statamic\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User as UserFacade;
use Statamic\Widgets\Widget;
use UAMSWeb\Aether\People\Dashboard\DashboardScans;
use UAMSWeb\Aether\People\Duplicates\PeopleIdentifierComparison;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;

/**
 * CP dashboard widget surfacing clusters of likely-duplicate `people` entries (UAMS-Web/uams-statamic-archive#839).
 *
 * It lists the clusters the scheduled `people:scan-dashboard-lists` command last found, each with its
 * confidence so a reviewer can launch the UAMS-Web/uams-statamic-archive#838 merge tool against it. It never
 * scans while it renders (UAMS-Web/aether-people#543): it reads the saved result and each member by id,
 * so a cluster whose members were merged or deleted since the scan drops out at once. The widget
 * only suggests, it never merges or mutates, and is shown only to users who hold
 * the `merge people entries` permission, since launching the merge requires it.
 *
 * A user the people editing scope covers (UAMS-Web/uams-statamic-archive#3182) sees only the clusters whose
 * every member is in their scope (UAMS-Web/uams-statamic-archive#3197), since the merge refuses any other.
 */
class DuplicatePeople extends Widget
{
    /**
     * The Blade view the widget renders, found through the add-on's view location, after a host's copy.
     *
     * @var view-string
     */
    private const string VIEW = 'widgets.duplicate_people';

    /**
     * The permission required to see and act on flagged duplicates.
     */
    private const string PERMISSION = 'merge people entries';

    /**
     * Default maximum clusters to display.
     */
    // PCOV attributes no coverage to a constant's initializer. The limit tests pin the fallback (a limit below 1
    // lists both clusters), and no test needs 25 clusters, so the value itself is not asserted.
    // @pest-mutate-ignore: IncrementInteger, DecrementInteger
    private const int DEFAULT_LIMIT = 25;

    /**
     * Render the widget, or nothing when the viewer cannot merge.
     */
    #[\Override]
    public function html(): string|View
    {
        // Only users who can merge see the tool, launching a merge requires it.
        /** @var User|null $user */
        $user = UserFacade::current();

        if ($user === null || ! $user->can(self::PERMISSION)) {
            // Hidden for users without the merge permission
            return '';
        }

        $saved = app(DashboardScans::class)->duplicates();

        // Render the cluster listing with a launch link per cluster
        return view(self::VIEW, [
            'title' => $this->config('title', __('Potential Duplicate People')),
            'scanned_at' => $saved['scanned_at'] ?? null,
            'clusters' => $saved === null ? [] : $this->clusters($saved['items'], $user),
            'not_duplicates_list_url' => cp_route('people-merge.not-duplicates'),
        ]);
    }

    /**
     * The saved clusters the viewer may merge, as display rows, up to the limit.
     *
     * @param  list<array{confidence: string, signals: list<string>, ids: list<string>, notes: list<string>}>  $saved  The saved clusters
     * @param  User  $user  The viewer
     * @return list<array{confidence: string, signals: string, notes: list<string>, members: list<array{title: string, edit_url: string}>, member_ids: list<string>, not_duplicates_url: string, merge_url: string, count: int}>
     */
    private function clusters(array $saved, User $user): array
    {
        // Resolve display limit from config
        $limitValue = $this->config('limit', self::DEFAULT_LIMIT);
        // The limit is only compared with a count, and a numeric string compares as its number, so the cast is not observable.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveIntegerCast
        $limit = \is_scalar($limitValue) ? (int) $limitValue : self::DEFAULT_LIMIT;
        $limit = $limit < 1 ? self::DEFAULT_LIMIT : $limit;

        $scope = app(PeopleEditingScope::class);
        $scoped = $scope->appliesTo($user);

        $rows = [];

        foreach ($saved as $cluster) {
            // Read the members again, since a merge or a deletion since the scan removes them
            $members = [];
            $memberIds = [];
            $memberEntries = [];
            $inScope = true;

            foreach ($cluster['ids'] as $id) {
                $entry = EntryFacade::find($id);

                if (! $entry instanceof Entry) {
                    continue;
                }

                // A scoped viewer sees only a cluster whose every live member they may edit
                if ($scoped && ! $scope->allows($user, $entry)) {
                    $inScope = false;

                    // Reading on after the first member out of scope changes nothing, since the cluster is already dropped.
                    // owner: @joshdaugherty, review: 2027-01-30
                    // @pest-mutate-ignore: BreakToContinue
                    break;
                }

                $members[] = [
                    'title' => DashboardScans::displayTitle($entry),
                    // An entry in a routed collection always has an edit URL, so the fallback is a type narrowing no test reaches.
                    // @pest-mutate-ignore: EmptyStringToNotEmpty
                    'edit_url' => $this->stringOr($entry->editUrl(), ''),
                ];
                $memberIds[] = $id;
                $memberEntries[] = $entry;
            }

            // A cluster still needs two live members to be worth merging
            // A cluster with no member has no allowed pair, so the check below skips it too.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: DecrementInteger
            if (! $inScope || \count($members) < 2) {
                continue;
            }

            // An editor may have marked the members as different people since the scan (UAMS-Web/aether-people#548)
            if (! PeopleIdentifierComparison::forEntries($memberEntries)->hasAllowedPair($memberIds)) {
                continue;
            }

            // Build the launch URL for the UAMS-Web/uams-statamic-archive#838 merge reconciliation screen
            $mergeUrl = cp_route('people-merge.show', ['ids' => implode(',', $memberIds)]);

            $rows[] = [
                'confidence' => $cluster['confidence'],
                'signals' => implode(', ', $cluster['signals']),
                'notes' => $cluster['notes'],
                'members' => $members,
                'member_ids' => $memberIds,
                // cp_route() returns a string, so the fallback is a type narrowing no test reaches.
                // owner: @joshdaugherty, review: 2027-01-30
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                'not_duplicates_url' => $this->stringOr(cp_route('people-merge.not-duplicates.store'), ''),
                // cp_route() returns a string, so the fallback is a type narrowing no test reaches.
                // @pest-mutate-ignore: EmptyStringToNotEmpty
                'merge_url' => \is_string($mergeUrl) ? $mergeUrl : '',
                'count' => \count($memberIds),
            ];

            if (\count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Coerce a scalar to string, using the fallback for non-scalars.
     */
    private function stringOr(mixed $value, string $fallback): string
    {
        // The only caller passes an edit URL that is already a string, so the cast changes nothing.
        // @pest-mutate-ignore: RemoveStringCast
        return \is_scalar($value) ? (string) $value : $fallback;
    }
}
