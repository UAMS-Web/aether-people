<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User;
use Statamic\Policies\EntryPolicy;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;

/**
 * Statamic's entry policy, with the entries of each registered collection limited
 * to the organizations of the user's groups (UAMS-Web/uams-statamic-archive#3182, generalized in UAMS-Web/aether-people#285).
 *
 * The permission checks are Statamic's own; this only adds that a scoped user may
 * view, edit, delete or publish an entry of a registered collection when the entry
 * is in their scope (see {@see EditingScope}), and neither creating nor deleting may
 * change the tree position of an entry outside it. Every other collection, and every
 * administrator, is left exactly as Statamic decides. The role scoped editors hold
 * carries no publish permission, so in practice only administrators publish; the
 * scope on publishing covers a role that is later given that permission.
 */
class ScopedEntryPolicy extends EntryPolicy
{
    /**
     * Determine if an entry can be viewed.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $entry  The entry to view
     * @return bool
     */
    #[\Override]
    public function view($user, $entry)
    {
        return parent::view($user, $entry) && $this->inScope($user, $entry);
    }

    /**
     * Determine if an entry can be edited.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $entry  The entry to edit
     * @return bool
     */
    #[\Override]
    public function edit($user, $entry)
    {
        return parent::edit($user, $entry) && $this->inScope($user, $entry);
    }

    /**
     * Determine if an entry can be deleted.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $entry  The entry to delete
     * @return bool
     */
    #[\Override]
    public function delete($user, $entry)
    {
        /**
         * @var Authenticatable $user
         * @var Entry $entry
         */
        return parent::delete($user, $entry)
            && $this->inScope($user, $entry)
            && ! app(EditingScope::class)->movesOutOfScopeEntry($user, $entry);
    }

    /**
     * Determine if the entry a create request describes can be stored.
     *
     * The parent of a new entry is only in the request: Statamic places the entry in the
     * tree after saving it, so this is the one point that can refuse before anything is written.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $collection  The collection to create in
     * @param  mixed  $site  The site to create in
     * @return bool
     */
    #[\Override]
    public function store($user, $collection, $site = null)
    {
        return parent::store($user, $collection, $site) && $this->parentInScope($user, $collection);
    }

    /**
     * Determine if an entry, or entries in a collection, can be published.
     *
     * A collection is passed when the Control Panel asks whether publishing is
     * offered at all; only a single entry is scoped.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $entry  The entry, or the collection, to publish in
     * @return bool
     */
    #[\Override]
    public function publish($user, $entry)
    {
        return parent::publish($user, $entry) && $this->inScope($user, $entry);
    }

    /**
     * Whether the entry is outside the registered collections, or the user may act on it.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $entry  The entry acted on
     */
    private function inScope(mixed $user, mixed $entry): bool
    {
        // A collection is passed to publish(), and only a single entry is scoped
        if (! $entry instanceof Entry) {
            return true;
        }

        $user = User::fromUser($user);

        // phpstan requires this null guard; the parent policy methods read the user first and
        // fail on null, so no caller reaches it.
        // @pest-mutate-ignore: FalseToTrue, RemoveEarlyReturn
        if ($user === null) {
            return false;
        }

        return app(EditingScope::class)->mayActOn($user, $entry);
    }

    /**
     * Whether the parent named by the create request is one the user may place an entry under.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $collection  The collection to create in
     */
    private function parentInScope(mixed $user, mixed $collection): bool
    {
        /**
         * @var Authenticatable $user
         * @var Collection $collection
         */
        $parent = request()->input('_parent');

        /** @var string $handle */
        $handle = $collection->handle();
        $scope = app(EditingScope::class);

        if (! $parent || ! app(EditingScopeRegistry::class)->has($handle) || ! $scope->appliesTo($user)) {
            return true;
        }

        $parent = is_string($parent) ? EntryFacade::find($parent) : null;

        return $parent instanceof Entry && $scope->mayPlaceUnder($user, $parent);
    }
}
