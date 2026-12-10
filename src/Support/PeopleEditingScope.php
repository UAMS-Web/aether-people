<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\EditingScope\EditingScope;

/**
 * The `people` collection's view of the {@see EditingScope}, for the code that
 * only ever asks about people (UAMS-Web/uams-statamic-archive#3182, generalized in UAMS-Web/aether-people#285).
 *
 * `people` is the first collection registered with the editing scope; the rules
 * of the scope are documented on {@see EditingScope}.
 */
final class PeopleEditingScope
{
    /**
     * The collection whose editing this narrows to.
     */
    public const string COLLECTION = 'people';

    /**
     * The user group field holding the organizations the group may edit.
     */
    public const string GROUP_FIELD = EditingScope::GROUP_FIELD;

    private readonly EditingScope $scope;

    public function __construct(?EditingScope $scope = null)
    {
        $this->scope = $scope ?? app(EditingScope::class);
    }

    /**
     * Whether a user's `people` access is limited to their groups' organizations.
     *
     * @param  Authenticatable|null  $user  The user to check
     */
    public function appliesTo(?Authenticatable $user): bool
    {
        return $this->scope->appliesTo($user);
    }

    /**
     * Whether an entry is a `people` entry.
     *
     * @param  mixed  $entry  The entry a policy or listener was handed
     */
    public function governs(mixed $entry): bool
    {
        return $this->governedEntry($entry) instanceof Entry;
    }

    /**
     * The entry, typed as one, when it is a `people` entry.
     *
     * For a caller that goes on to use the entry: a type assertion on governs() would
     * carry only the instanceof half of the check, so the analyzer would read every
     * false result for an entry as impossible.
     *
     * @param  mixed  $entry  The entry a policy or listener was handed
     * @return Entry|null The `people` entry, or null for anything else
     */
    public function governedEntry(mixed $entry): ?Entry
    {
        return $entry instanceof Entry && $entry->collectionHandle() === self::COLLECTION
            ? $entry
            : null;
    }

    /**
     * Whether a `people` entry links to one of the user's organizations.
     *
     * @param  Authenticatable  $user  The user acting
     * @param  Entry  $entry  The `people` entry acted on
     */
    public function allows(Authenticatable $user, Entry $entry): bool
    {
        return $this->scope->allows($user, $entry);
    }

    /**
     * The ids of the `people` entries that link to one of the user's organizations.
     *
     * @param  Authenticatable  $user  The user acting
     * @return list<string>
     */
    public function editableEntryIds(Authenticatable $user): array
    {
        return $this->scope->linkedEntryIds($user, self::COLLECTION);
    }

    /**
     * The ids of the `people` entries that link to none of the user's organizations.
     *
     * @param  Authenticatable  $user  The user acting
     * @return list<string>
     */
    public function outOfScopeEntryIds(Authenticatable $user): array
    {
        return $this->scope->outOfScopeEntryIds($user, self::COLLECTION);
    }

    /**
     * The organization ids the user's groups cover.
     *
     * @param  Authenticatable  $user  The user acting
     * @return list<string>
     */
    public function userOrganizationIds(Authenticatable $user): array
    {
        return $this->scope->userOrganizationIds($user);
    }

    /**
     * The ids of the organizations at the top of the `organizations` tree.
     *
     * @return list<string>
     */
    public function topLevelOrganizationIds(): array
    {
        return $this->scope->topLevelOrganizationIds();
    }

    /**
     * The organization ids an entry links to.
     *
     * @param  Entry  $entry  The `people` entry
     * @return list<string>
     */
    public function entryOrganizationIds(Entry $entry): array
    {
        return $this->scope->entryOrganizationIds($entry);
    }
}
