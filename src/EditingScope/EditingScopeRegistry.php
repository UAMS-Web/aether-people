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
