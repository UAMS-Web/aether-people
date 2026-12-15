<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\EditingScope;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\User;
use Statamic\Facades\YAML;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;

/**
 * Refuses a scoped editor's save that would change a `people` entry outside their
 * organizations through a relationship sync (UAMS-Web/uams-statamic-archive#3223, decided there to cover every
 * field the addon syncs into `people`).
 *
 * The Stillat relationships addon keeps each field below in sync with its
 * reciprocal on `people` (registered in `StillatRelationshipsServiceProvider`),
 * and writes the person with `saveQuietly()` after the save, so
 * `EnforcePeopleEditingScope` never sees that write. Adding a person to
 * one of these fields, or removing one, rewrites that person's record, so a
 * scoped editor may only add or remove people in scope. People already listed
 * and left unchanged do not block the save, so an entry that lists another
 * organization's person stays editable. Listing another organization's person is
 * an administrator's change.
 *
 * The addon writes on `EntrySaved` and only records state on `EntrySaving`, so
 * refusing here stops both the entry and the person being written. It is subscribed
 * by the add-on's service provider after `EnforcePeopleEditingScope` (UAMS-Web/uams-statamic-archive#3240).
 *
 * Another add-on declares its own syncs with {@see EditingScopeRegistry::registerSync()}, and
 * the same refusal covers entries of its registered collections (UAMS-Web/aether-people#287). The
 * name predates them.
 */
class EnforcePeopleScopeOnProviderSync
{
    public function __construct(
        protected EditingScope $scope,
        protected EditingScopeRegistry $registry
    ) {}

    /**
     * The synced field on each collection whose reciprocal is on `people`.
     *
     * A method rather than a constant, so the mutation runner tests each item.
     *
     * @return array<string, string> Field handle keyed by collection handle.
     */
    public static function syncedFields(): array
    {
        return [
            'clinical_locations' => 'physician_locations',
            'clinical_expertise' => 'clinical_providers',
            'clinical_conditions' => 'clinical_providers',
            'clinical_services' => 'clinical_providers',
            'clinical_resources' => 'clinical_providers',
            'recognition_lists' => 'members',
        ];
    }

    /**
     * Abort the save when a scoped user adds or removes an out-of-scope person.
     *
     * @throws AuthorizationException When an added or removed person is outside the scope
     */
    public function handle(EntrySaving $event): void
    {
        $entry = $event->entry;

        // Check whether the entry is in a collection with a sync to people, or one registered with the scope
        if (! $entry instanceof Entry) {
            return;
        }

        $collection = $entry->collectionHandle();
        $syncs = \is_string($collection) ? $this->syncs($collection) : [];

        // Only a signed-in user is limited; `mayActOn()` allows everything to one the scope does not apply to
        $user = User::current();

        if ($user === null) {
            return;
        }

        foreach ($syncs as ['field' => $field, 'target' => $target]) {
            $this->refuseOutOfScope($user, $entry, $field, $target);
        }
    }

    /**
     * The syncs that run when an entry of a collection is saved: the people ones above,
     * and those another add-on declared.
     *
     * @return list<array{field: string, target: string}>
     */
    private function syncs(string $collection): array
    {
        $field = self::syncedFields()[$collection] ?? null;
        $declared = $this->registry->syncs($collection);

        return $field === null
            ? $declared
            : [['field' => $field, 'target' => PeopleEditingScope::COLLECTION], ...$declared];
    }

    /**
     * Refuse a change to one synced field that adds or removes an entry out of scope.
     *
     * @throws AuthorizationException When an added or removed entry is outside the scope
     */
    private function refuseOutOfScope(Authenticatable $user, Entry $entry, string $field, string $target): void
    {
        // Find the entries added to or removed from the field by this save, reading
        // what is stored rather than anything the repository hands back or the entry's
        // original data, which a lookup during the save can overwrite
        $before = $this->ids($this->storedValue($entry, $field));
        $after = $this->ids($entry->get($field));
        $changed = array_merge(array_diff($after, $before), array_diff($before, $after));

        foreach ($changed as $id) {
            $other = EntryFacade::find($id);

            // Skip an id that names no entry of the collection the sync rewrites, and one
            // the user may act on, which includes every entry of an unregistered collection
            if (! $other instanceof Entry || $other->collectionHandle() !== $target || $this->scope->mayActOn($user, $other)) {
                continue;
            }

            throw new AuthorizationException(sprintf(
                $target === PeopleEditingScope::COLLECTION
                    ? 'You cannot add or remove %s: they are not linked to an organization you edit for. Ask an administrator to change them.'
                    : 'You cannot add or remove %s: it is not linked to an organization you edit for. Ask an administrator to change it.',
                $this->label($other, $id),
            ));
        }
    }

    /**
     * Read a field from the entry as it is stored, before this save.
     *
     * The stored file is read first, because nothing in memory is reliable here: Statamic's own
     * repository returns the stored instance from `find()`, and that instance already carries this
     * save's values, and its original data is synced to those values again by any lookup made
     * after the Control Panel merged them in (a URI uniqueness check is one). The file holds what was
     * last written whatever the host's repository returns.
     *
     * @param  Entry  $entry  The entry being saved
     * @param  string  $field  The field handle
     * @return mixed The stored value, or null for an entry not yet stored
     */
    private function storedValue(Entry $entry, string $field): mixed
    {
        $id = $entry->id();

        // Check whether the entry has been stored before
        if ($id === null) {
            return null;
        }

        // Read the file the entry was loaded from, when it has one that still exists
        $path = $entry->initialPath();

        if (\is_string($path) && is_file($path)) {
            return YAML::file($path)->parse()[$field] ?? null;
        }

        // An entry with no file of its own, such as one built in code with the id of a stored
        // entry, falls back to the repository's stored copy
        $stored = EntryFacade::find($id);

        // Treat an entry the repository does not hold, or hands back as the same
        // instance, as new, so every listed person is checked
        if (! $stored instanceof Entry || $stored === $entry) {
            return null;
        }

        return $stored->get($field);
    }

    /**
     * Name an entry for a refusal message, as `Title [id]`.
     *
     * @param  Entry  $other  The entry the save would change
     * @param  string  $id  The id it was found by
     */
    private function label(Entry $other, string $id): string
    {
        $title = $other->get('title');

        return sprintf(
            '%s [%s]',
            \is_string($title) && $title !== '' ? $title : 'Untitled',
            $id,
        );
    }

    /**
     * Normalize a stored relationship value to the entry ids it lists.
     *
     * An id that names no entry, such as an empty string, is skipped by the
     * caller, so only values that are not strings are dropped here.
     *
     * @param  mixed  $value  The field value, a single id or a list of ids
     * @return array<array-key, string> The string ids
     */
    private function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_filter($values, is_string(...));
    }
}
