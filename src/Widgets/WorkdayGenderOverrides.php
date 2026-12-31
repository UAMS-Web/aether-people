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
use UAMSWeb\Aether\People\Support\PeopleEditingScope;
use UAMSWeb\Aether\People\Support\WorkdayGender;

/**
 * CP dashboard widget listing the `people` entries whose gender override Workday
 * has since disagreed with (UAMS-Web/uams-statamic-archive#3187, decided on UAMS-Web/uams-statamic-archive#3132).
 *
 * It lists the people the scheduled `people:scan-dashboard-lists` command last found, and reads each one
 * again by id when it renders (UAMS-Web/aether-people#543), so it never queries `people` and a person
 * cleared since the scan leaves the list at once.
 *
 * Each row offers the two ways to clear the flag: confirm the override, or take
 * Workday's value. It is shown only to users who may edit people entries, and a
 * user the people editing scope covers sees only the entries in their scope,
 * since the actions refuse any other. Nobody is emailed about a flag; this list
 * is where it surfaces.
 */
class WorkdayGenderOverrides extends Widget
{
    /**
     * The Blade view the widget renders, found through the add-on's view location, after a host's copy.
     *
     * @var view-string
     */
    private const string VIEW = 'widgets.workday_gender_overrides';

    /**
     * The permission required to see and clear flagged overrides.
     */
    private const string PERMISSION = 'edit people entries';

    /**
     * Default maximum entries to display.
     */
    // PCOV attributes no coverage to a constant's initializer, so its mutants report uncovered. The
    // limit tests pin the fallback behavior (a limit below 1 lists both entries), and no test needs 25
    // flagged entries, so the value itself is not asserted.
    // @pest-mutate-ignore: IncrementInteger, DecrementInteger
    private const int DEFAULT_LIMIT = 25;

    /**
     * Render the widget, or nothing when the viewer cannot edit people.
     */
    #[\Override]
    public function html(): string|View
    {
        /** @var User|null $user */
        $user = UserFacade::current();

        if ($user === null || ! $user->can(self::PERMISSION)) {
            return '';
        }

        $saved = app(DashboardScans::class)->genderOverrides();

        return view(self::VIEW, [
            'title' => $this->config('title', __('Gender Overrides to Review')),
            'scanned_at' => $saved['scanned_at'] ?? null,
            'rows' => $saved === null ? [] : $this->rows($saved['items'], $user),
        ]);
    }

    /**
     * The saved people still flagged that the viewer may edit, as display rows, up to the limit.
     *
     * @param  list<array{id: string, title: string}>  $saved  The saved people, in title order
     * @param  User  $user  The viewer
     * @return list<array{id: string, title: string, edit_url: string, gender: string, workday_gender: string, confirm_url: string, take_url: string}>
     */
    private function rows(array $saved, User $user): array
    {
        // Resolve the display limit from config
        $limitValue = $this->config('limit', self::DEFAULT_LIMIT);
        // The limit is only compared with a count, and a numeric string compares as its number, so the cast is not observable.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveIntegerCast
        $limit = \is_scalar($limitValue) ? (int) $limitValue : self::DEFAULT_LIMIT;
        $limit = $limit < 1 ? self::DEFAULT_LIMIT : $limit;

        $gender = app(WorkdayGender::class);
        $scope = app(PeopleEditingScope::class);
        $scoped = $scope->appliesTo($user);

        $rows = [];

        foreach ($saved as $person) {
            // Read the person again, since confirming, changing or deleting an entry since the scan takes it off the list
            $entry = EntryFacade::find($person['id']);

            if (! $entry instanceof Entry || ! $gender->isFlagged($entry)) {
                continue;
            }

            // Limit a scoped viewer to the entries they may edit, since the actions refuse any other
            if ($scoped && ! $scope->allows($user, $entry)) {
                continue;
            }

            $id = $person['id'];

            $rows[] = [
                'id' => $id,
                'title' => DashboardScans::displayTitle($entry),
                'edit_url' => $this->stringOr($entry->editUrl()),
                'gender' => $this->stringOr($entry->get(WorkdayGender::FIELD)),
                'workday_gender' => $this->stringOr($entry->get(WorkdayGender::WORKDAY_FIELD)),
                'confirm_url' => $this->stringOr(cp_route('people-workday-gender.confirm', ['id' => $id])),
                'take_url' => $this->stringOr(cp_route('people-workday-gender.take', ['id' => $id])),
            ];

            if (\count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * The value when it is a string, and otherwise the empty string.
     *
     * @param  mixed  $value  The value to show
     */
    private function stringOr(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
