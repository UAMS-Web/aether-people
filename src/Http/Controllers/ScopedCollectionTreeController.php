<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\Request;
use Statamic\Contracts\Entries\Collection;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\Collections\CollectionTreeController;
use UAMSWeb\Aether\People\EditingScope\EditingScope;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;

/**
 * Statamic's collection tree, showing a scoped user only the entries in their scope for a
 * registered collection (UAMS-Web/aether-people#286).
 *
 * The tree also serves the entry picker of a structured collection, so it is filtered
 * rather than refused. An entry in scope below one out of scope moves up to take its
 * place. Saving the tree is refused by the collection policy.
 */
class ScopedCollectionTreeController extends CollectionTreeController
{
    /**
     * The pages of a collection's tree.
     *
     * @return array<mixed>
     */
    #[\Override]
    public function index(Request $request, Collection $collection)
    {
        /** @var array{pages: array<mixed>} $tree */
        $tree = parent::index($request, $collection);

        /** @var EntryCollection $collection */
        $handle = $collection->handle();
        $user = User::current();
        $scope = app(EditingScope::class);

        // phpstan requires these guards; the routes require a signed-in user and a collection has a handle.
        // @pest-mutate-ignore: RemoveEarlyReturn, BooleanOrToBooleanAnd
        if ($user === null || ! \is_string($handle)) {
            return $tree;
        }

        if (! app(EditingScopeRegistry::class)->has($handle) || ! $scope->appliesTo($user)) {
            return $tree;
        }

        $tree['pages'] = $this->inScope($tree['pages'], array_flip($scope->editableEntryIds($user, $handle)));

        return $tree;
    }

    /**
     * The pages in scope, each out-of-scope page replaced by its children in scope.
     *
     * @param  array<mixed>  $pages
     * @param  array<string, int>  $editable  The editable entry ids, as keys
     * @return list<array<mixed>>
     */
    private function inScope(array $pages, array $editable): array
    {
        $kept = [];

        foreach ($pages as $page) {
            // phpstan requires this type guard; every page is an array.
            // @pest-mutate-ignore: ContinueToBreak
            if (! \is_array($page)) {
                continue;
            }

            $children = \is_array($page['children'] ?? null) ? $this->inScope($page['children'], $editable) : [];
            $entry = $page['entry'] ?? null;

            if (\is_string($entry) && isset($editable[$entry])) {
                $kept[] = [...$page, 'children' => $children];

                continue;
            }

            $kept = [...$kept, ...$children];
        }

        return $kept;
    }
}
