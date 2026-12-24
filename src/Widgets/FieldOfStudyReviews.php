<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Widgets;

use Illuminate\View\View;
use Statamic\Auth\User;
use Statamic\Facades\User as UserFacade;
use Statamic\Widgets\Widget;
use UAMSWeb\Aether\People\Support\FieldOfStudyFreeTextUses;

/**
 * CP dashboard widget counting the free-text fields of study still to review, linking to the page that
 * lists them (UAMS-Web/aether-people#423, shape decided on UAMS-Web/aether-people#425).
 *
 * It is shown only to super admin users, and reads the cached scan in {@see FieldOfStudyFreeTextUses}, so
 * a dashboard load does not scan the people entries.
 */
class FieldOfStudyReviews extends Widget
{
    /**
     * The Blade view the widget renders, found through the add-on's view location, after a host's copy.
     *
     * @var view-string
     */
    private const string VIEW = 'widgets.field_of_study_reviews';

    /**
     * Render the widget, or nothing when the viewer is not a super admin.
     */
    #[\Override]
    public function html(): string|View
    {
        /** @var User|null $user */
        $user = UserFacade::current();

        if ($user === null || ! $user->isSuper()) {
            return '';
        }

        $uses = app(FieldOfStudyFreeTextUses::class)->uses();
        $unreviewed = array_filter($uses, static fn (array $use): bool => $use['status'] === null);

        return view(self::VIEW, [
            'title' => $this->config('title', __('Free-Text Fields of Study to Review')),
            'unreviewed' => \count($unreviewed),
            'total' => \count($uses),
            'url' => cp_route('people-field-of-study-reviews.index'),
        ]);
    }
}
