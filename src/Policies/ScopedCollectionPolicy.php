<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Policies;

use Statamic\Entries\Collection;
use Statamic\Facades\User;
use Statamic\Policies\CollectionPolicy;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;

/**
 * Statamic's collection policy, with reordering refused to a scoped user in a registered
 * collection (UAMS-Web/aether-people#286).
 *
 * Saving a tree moves every entry in it and checks only the `reorder` permission, so no
 * per-entry scope can limit it. Super users and holders of `configure collections` are
 * allowed by Statamic's own `before()` and never reach this method.
 */
class ScopedCollectionPolicy extends CollectionPolicy
{
    /**
     * Determine if a collection's entries can be reordered.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $collection  The collection to reorder
     * @return bool
     */
    #[\Override]
    public function reorder($user, $collection)
    {
        return parent::reorder($user, $collection) && ! $this->isLimited($user, $collection);
    }

    /**
     * Whether the editing scope limits this user in this collection.
     *
     * @param  mixed  $user  The authenticated user
     * @param  mixed  $collection  The collection acted on
     */
    private function isLimited(mixed $user, mixed $collection): bool
    {
        // phpstan requires these type guards; the parent method fails on any other type.
        // @pest-mutate-ignore: InstanceOfToTrue, RemoveEarlyReturn, FalseToTrue
        if (! $collection instanceof Collection) {
            return false;
        }

        $handle = $collection->handle();

        return \is_string($handle)
            && app(EditingScopeRegistry::class)->has($handle)
            && app(EditingScope::class)->appliesTo(User::fromUser($user));
    }
}
