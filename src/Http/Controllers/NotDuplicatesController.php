<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Statamic\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\CP\Toast;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User as UserFacade;
use Statamic\Http\Controllers\CP\CpController;
use UAMSWeb\Aether\People\Dashboard\DashboardScans;
use UAMSWeb\Aether\People\Duplicates\NotDuplicateMarks;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;

/**
 * Marks people as different people, and puts a pair back (UAMS-Web/aether-people#548).
 *
 * Marking and undoing need the same permission as a merge, and follow the people editing scope: a user it limits
 * may mark or put back only a pair whose two entries are both in their scope. A mark writes the entry of the pair
 * with the lower id, and never changes or deletes a person.
 */
class NotDuplicatesController extends CpController
{
    /**
     * The permission required for every endpoint here.
     */
    private const string PERMISSION = 'merge people entries';

    /**
     * Render the list of marked pairs, with an action that puts each back.
     */
    public function index(NotDuplicateMarks $marks, PeopleEditingScope $scope): InertiaResponse
    {
        $this->authorize(self::PERMISSION);

        $user = UserFacade::current();
        $pairs = [];

        foreach ($marks->all() as $pair) {
            $first = $this->person($pair['a']);
            $second = $this->person($pair['b']);

            // The first of a pair is the entry that holds the mark, so it is always a person.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: InstanceOfToTrue, ContinueToBreak
            if (! $first instanceof Entry) {
                continue;
            }

            if (! $second instanceof Entry) {
                continue;
            }

            // A Control Panel request always has a user, so the type check only narrows the type.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: InstanceOfToTrue
            if ($user instanceof User && $scope->appliesTo($user) && (! $scope->allows($user, $first) || ! $scope->allows($user, $second))) {
                continue;
            }

            $by = $pair['by'] === null ? null : UserFacade::find($pair['by']);

            $pairs[] = [
                'a' => ['id' => $pair['a'], 'title' => DashboardScans::displayTitle($first), 'edit_url' => $this->text($first->editUrl())],
                'b' => ['id' => $pair['b'], 'title' => DashboardScans::displayTitle($second), 'edit_url' => $this->text($second->editUrl())],
                'by' => $by instanceof User ? ($this->text($by->name()) ?: $this->text($by->email())) : null,
                'at' => $pair['at'],
            ];
        }

        return Inertia::render('aether-people::PeopleNotDuplicates', [
            'pairs' => $pairs,
            'undoUrl' => cp_route('people-merge.not-duplicates.undo'),
            'mergeUrl' => cp_route('people-merge.show'),
        ]);
    }

    /**
     * Mark people as different people: every pair among `ids`, or the pairs named in `pairs`.
     */
    public function store(Request $request, NotDuplicateMarks $marks, PeopleEditingScope $scope): JsonResponse|RedirectResponse
    {
        $this->authorize(self::PERMISSION);

        /** @var array{ids?: list<string>, pairs?: list<array{string, string}>} $validated */
        $validated = $request->validate([
            'ids' => ['array', 'min:2', 'required_without:pairs'],
            'ids.*' => ['string'],
            'pairs' => ['array', 'min:1'],
            'pairs.*' => ['array', 'size:2'],
            'pairs.*.*' => ['string'],
        ]);

        $pairs = $validated['pairs'] ?? $this->pairsAmong($validated['ids'] ?? []);

        $problem = $this->problemWith($pairs, $scope);

        if ($problem !== null) {
            return $request->wantsJson()
                ? response()->json(['message' => $problem], 422)
                : $this->refuse($problem);
        }

        $user = UserFacade::current();
        $userId = NotDuplicateMarks::userIdOf($user);
        $marked = 0;

        foreach ($pairs as [$a, $b]) {
            if ($marks->mark($a, $b, $userId)) {
                $marked++;
            }
        }

        if ($request->wantsJson()) {
            return response()->json(['marked' => $marked]);
        }

        $this->success(__('Marked as different people.'));

        return back();
    }

    /**
     * Put a marked pair back, so the detector may list it again.
     */
    public function undo(Request $request, NotDuplicateMarks $marks, PeopleEditingScope $scope): JsonResponse|RedirectResponse
    {
        $this->authorize(self::PERMISSION);

        /** @var array{a: string, b: string} $validated */
        $validated = $request->validate(['a' => ['required', 'string'], 'b' => ['required', 'string']]);

        $problem = $this->problemWith([[$validated['a'], $validated['b']]], $scope);

        if ($problem !== null) {
            return $request->wantsJson()
                ? response()->json(['message' => $problem], 422)
                : $this->refuse($problem);
        }

        $undone = $marks->unmark($validated['a'], $validated['b']);

        if ($request->wantsJson()) {
            return response()->json(['undone' => $undone]);
        }

        $this->success(__('Put back. The pair may be listed as duplicates again.'));

        return back();
    }

    /**
     * Every pair among the ids.
     *
     * @param  list<string>  $ids
     * @return list<array{string, string}>
     */
    private function pairsAmong(array $ids): array
    {
        // A repeated id would pair a person with themselves and repeat a pair, and a mark refuses both, so the count is the same.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: UnwrapArrayUnique
        $ids = array_values(array_unique($ids));
        $pairs = [];

        foreach ($ids as $position => $id) {
            // Starting the slice earlier pairs a person with themselves or repeats a pair, and a mark refuses both.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: UnwrapArraySlice, DecrementInteger
            foreach (\array_slice($ids, $position + 1) as $other) {
                $pairs[] = [$id, $other];
            }
        }

        return $pairs;
    }

    /**
     * What stops the user marking or putting back these pairs, or null: an entry that is not a person, or that the
     * people editing scope keeps from them.
     *
     * @param  list<array{string, string}>  $pairs
     */
    private function problemWith(array $pairs, PeopleEditingScope $scope): ?string
    {
        $user = UserFacade::current();

        foreach ($pairs as $pair) {
            foreach ($pair as $id) {
                $entry = $this->person($id);

                if (! $entry instanceof Entry) {
                    return __('The entry :id is not a person.', ['id' => $id]);
                }

                // A Control Panel request always has a user, so the type check only narrows the type.
                // owner: @joshdaugherty, review: 2027-01-30
                // @pest-mutate-ignore: InstanceOfToTrue
                if ($user instanceof User && $scope->appliesTo($user) && ! $scope->allows($user, $entry)) {
                    return __('You cannot change :name: they are not linked to an organization you edit for.', ['name' => DashboardScans::displayTitle($entry)]);
                }
            }
        }

        return null;
    }

    /**
     * A value that is text, or an empty string.
     */
    private function text(mixed $value): string
    {
        // Statamic types a name and a URL loosely; the fallback only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($value) ? $value : '';
    }

    private function refuse(string $message): RedirectResponse
    {
        Toast::error($message);

        return back();
    }

    private function person(string $id): ?Entry
    {
        $entry = EntryFacade::find($id);

        return $entry instanceof Entry && $entry->collectionHandle() === PeopleCollection::handle() ? $entry : null;
    }
}
