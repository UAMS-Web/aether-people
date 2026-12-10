<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\EditingScope;

use Illuminate\Container\Attributes\Singleton;
use InvalidArgumentException;

/**
 * The collections whose Control Panel editing is limited to the organizations of
 * the editor's user groups (UAMS-Web/aether-people#285, decided on UAMS-Web/aether-clinical#125).
 *
 * This add-on registers `people`. Another add-on registers a collection while it
 * boots, and the one entry policy, listing hook and save listener then serve it.
 * A collection that is never registered is left exactly as Statamic decides.
 *
 * The container resolves one shared instance (`#[Singleton]`), so a registration made
 * before this add-on's service provider has registered is not lost.
 */
#[Singleton]
final class EditingScopeRegistry
{
    /**
     * The fields that link an entry to an organization, keyed by collection handle;
     * null reads every organizations field in the entry's blueprint.
     *
     * @var array<string, list<string>|null>
     */
    private array $collections = [];

    /**
     * Scope a collection. Registering a handle again replaces the earlier registration.
     *
     * @param  string  $collection  The collection's handle
     * @param  list<string>|null  $fields  The top-level blueprint fields that link an entry to an organization:
     *                                     `entries` fields targeting `organizations`, or replicator or Bard fields
     *                                     holding them. Null reads every such field.
     *
     * @throws InvalidArgumentException When the handle or the list of fields is empty
     */
    public function register(string $collection, ?array $fields = null): void
    {
        if ($collection === '') {
            throw new InvalidArgumentException('A collection needs a non-empty handle to register.');
        }

        if ($fields === []) {
            throw new InvalidArgumentException('Name at least one organization field, or pass null to read them all.');
        }

        $this->collections[$collection] = $fields;
    }

    /**
     * The relationship syncs that rewrite other entries, keyed by the saved entry's collection.
     *
     * @var array<string, list<array{field: string, target: string}>>
     */
    private array $syncs = [];

    /**
     * Declare a relationship sync, so a scoped user cannot use it to change an entry out of their scope.
     *
     * Saving an entry of `$source` that adds or removes an id in `$field` rewrites that entry of
     * `$target` without a save the scope can see. The change is refused when the entry is in a
     * registered collection and out of scope. A pair synced in both directions is declared twice.
     *
     * @param  string  $source  The collection of the entry being saved
     * @param  string  $field  The top-level field on it the sync reads
     * @param  string  $target  The collection of the entries the sync rewrites
     *
     * @throws InvalidArgumentException When any argument is empty
     */
    public function registerSync(string $source, string $field, string $target): void
    {
        if ($source === '' || $field === '' || $target === '') {
            throw new InvalidArgumentException('A sync needs a source collection, a field and a target collection.');
        }

        $this->syncs[$source][] = ['field' => $field, 'target' => $target];
    }

    /**
     * The syncs that run when an entry of a collection is saved.
     *
     * @return list<array{field: string, target: string}>
     */
    public function syncs(string $source): array
    {
        return $this->syncs[$source] ?? [];
    }

    /**
     * Whether a collection is scoped.
     */
    public function has(string $collection): bool
    {
        return \array_key_exists($collection, $this->collections);
    }

    /**
     * The organization-link fields a collection registered, or null to read them all.
     *
     * @return list<string>|null
     */
    public function fields(string $collection): ?array
    {
        return $this->collections[$collection] ?? null;
    }
}
