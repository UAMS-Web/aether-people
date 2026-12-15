<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\EditingScope;

use Illuminate\Auth\Access\AuthorizationException;
use Statamic\Entries\Entry;
use Statamic\Events\EntryCreating;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User;
use Statamic\Structures\Page;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;

/**
 * Refuses a scoped user's new entry that Statamic would place under an entry outside their
 * organizations (UAMS-Web/aether-people#294).
 *
 * A duplicate is placed under its original's parent and a localization under its origin's.
 * Neither is a create request, so {@see ScopedEntryPolicy::store()}
 * does not see them. Statamic marks a duplicate with `duplicated_from`, which is read first
 * because a duplicated localization's origin is the new duplicate, not yet in the tree.
 */
class RefuseOutOfScopePlacement
{
    public function __construct(
        protected EditingScope $scope
    ) {}

    /**
     * Abort the creation when the entry's source sits under an out-of-scope entry.
     *
     * @throws AuthorizationException When the new entry would be placed under an entry the user may not act on
     */
    public function handle(EntryCreating $event): void
    {
        $user = User::current();

        // Imports and console commands have no user.
        if ($user === null) {
            return;
        }

        /** @var Entry $entry */
        $entry = $event->entry;

        $original = $entry->get('duplicated_from');
        $source = is_string($original) ? EntryFacade::find($original) : $entry->origin();

        if (! $source instanceof Entry) {
            return;
        }

        /** @var Page|null $page */
        $page = $source->parent();
        $parent = $page?->entry();

        if ($parent instanceof Entry && ! $this->scope->mayPlaceUnder($user, $parent)) {
            throw new AuthorizationException('This entry would be placed under an entry you do not edit. Ask someone who edits the parent entry to do this.');
        }
    }
}
