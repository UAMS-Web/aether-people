<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Facades\Statamic\Fieldtypes\RowId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Statamic\Auth\User as StatamicUser;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;
use UAMSWeb\Aether\People\Support\FieldOfStudyFreeTextUses;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewStore;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * The page listing every free-text field of study, and the endpoint that reviews one use
 * (UAMS-Web/aether-people#423, shape decided on UAMS-Web/aether-people#425).
 *
 * Both are for super admin users only. A review is written against the value the entry holds when the
 * request arrives. The request carries the value the page showed, and a review is refused when the two differ, so a
 * stale page cannot approve a value it did not show (UAMS-Web/aether-people#507).
 */
class FieldOfStudyReviewController extends CpController
{
    /**
     * Render the list, filtered by review state (unreviewed by default) and sorted.
     */
    public function index(Request $request, FieldOfStudyFreeTextUses $uses): InertiaResponse
    {
        $this->superOnly();

        // Unreviewed uses and the value order are the defaults, so anything else asked for falls back to them
        $filter = match ($asked = $request->string('filter')->toString()) {
            'approved', 'dismissed', 'all' => $asked,
            default => 'unreviewed',
        };
        $sort = match ($asked = $request->string('sort')->toString()) {
            'person', 'count' => $asked,
            default => 'value',
        };

        $all = $uses->uses();

        // How many uses hold each value, whatever the filter, so a repeated value stands out
        $counts = [];

        foreach ($all as $use) {
            $key = mb_strtolower($use['value']);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $rows = [];
        // Reviewer display names by stored user id, so each reviewer is looked up once however many rows they reviewed
        $names = [];

        foreach ($all as $use) {
            $state = $use['status'] ?? 'unreviewed';

            if ($filter !== 'all' && $state !== $filter) {
                continue;
            }

            $by = $use['by'];
            // Looking the user up on every row instead of once gives the same name, only slower
            // @pest-mutate-ignore: CoalesceEqualToEqual
            $reviewer = $names[$by] ??= $this->reviewerName($by);

            $rows[] = $use + ['state' => $state, 'value_count' => $counts[mb_strtolower($use['value'])], 'reviewer' => $reviewer];
        }

        usort($rows, static fn (array $a, array $b): int => match ($sort) {
            'count' => [$b['value_count'], mb_strtolower($a['value'])] <=> [$a['value_count'], mb_strtolower($b['value'])],
            'person' => mb_strtolower($a['title']) <=> mb_strtolower($b['title']),
            default => mb_strtolower($a['value']) <=> mb_strtolower($b['value']),
        });

        return Inertia::render('aether-people::FieldOfStudyReviews', [
            'rows' => $rows,
            'filter' => $filter,
            'sort' => $sort,
            'useCount' => \count($all),
            'valueCount' => \count($counts),
            'reviewUrl' => cp_route('people-field-of-study-reviews.review'),
            'indexUrl' => cp_route('people-field-of-study-reviews.index'),
        ]);
    }

    /**
     * Approve, dismiss or clear the review of one use.
     */
    public function review(Request $request, FieldOfStudyReviewStore $store): RedirectResponse
    {
        $user = $this->superOnly();

        $request->validate([
            'entry' => ['required', 'string'],
            'row' => ['required', 'string'],
            'field' => ['required', 'in:'.implode(',', FieldOfStudyFreeTextUses::FIELDS)],
            'status' => ['required', 'in:approved,dismissed,clear'],
            'value' => ['required_unless:status,clear', 'string'],
        ]);

        $entryId = $request->string('entry')->toString();
        $rowId = $request->string('row')->toString();
        $status = $request->string('status')->toString();

        $value = $this->currentValue($entryId, $rowId, $request->string('field')->toString());

        // Compared without outer spaces, no-break and invisible ones included, as a host's middleware trims the request
        if ($status !== 'clear' && Str::trim($value) !== Str::trim($request->string('value')->toString())) {
            $request->session()->flash('error', __('This text changed after the page was opened, so nothing was saved. Review the new text.'));

            return back();
        }

        if ($status === 'clear') {
            $store->clear($entryId, $rowId);
        } else {
            $userId = $user->getAuthIdentifier();
            // The test users are file users with string ids, so a numeric id (an Eloquent user) and a non-scalar one are not reachable
            // @pest-mutate-ignore: RemoveStringCast, EmptyStringToNotEmpty
            $store->record($entryId, $rowId, $value, $status, \is_scalar($userId) ? (string) $userId : '', now()->toIso8601String());
        }

        $this->success(__('Review saved.'));

        return back();
    }

    /**
     * The name to show for the user id stored with a review: the user's name, else their email address, else the
     * stored id itself when the user no longer exists, so a deleted user never fails the page.
     */
    private function reviewerName(string $id): string
    {
        $user = User::find($id);

        if (! $user instanceof StatamicUser) {
            return $id;
        }

        $name = $user->name();

        if (\is_string($name) && trim($name) !== '') {
            return $name;
        }

        $email = $user->email();

        return \is_string($email) ? $email : $id;
    }

    /**
     * The free text the entry's row holds now. A missing entry, row or value is a 404.
     */
    private function currentValue(string $entryId, string $rowId, string $field): string
    {
        $entry = EntryFacade::find($entryId);

        if (! $entry instanceof Entry || $entry->collectionHandle() !== PeopleCollection::handle()) {
            abort(404);
        }

        $education = $entry->get('education');

        foreach (\is_array($education) ? $education : [] as $row) {
            if (\is_array($row) && ($row[RowId::handle()] ?? null) === $rowId) {
                $value = $row[$field] ?? null;

                if (\is_string($value) && trim($value) !== '') {
                    return $value;
                }
            }
        }

        abort(404);
    }

    /**
     * The current user, once shown to be a super admin user. Anyone else is refused.
     */
    private function superOnly(): StatamicUser
    {
        $user = User::current();

        abort_unless($user instanceof StatamicUser && $user->isSuper(), 403);

        return $user;
    }
}
