<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Entries;

use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * Custom Entry class for the `people` collection.
 *
 * Suppresses the front-end profile page for a person whose visibility level
 * (`visibility_level`, see {@see PersonVisibility}) is below Full. The entry stays
 * published and queryable (it still feeds the listings and references its level
 * allows) but becomes non-routable, so Statamic returns a 404 for its
 * `people/{slug}` URL and `{{ url }}` resolves to null (a listing then renders
 * the name unlinked).
 *
 * The suppression hooks `route()`: returning null makes `Entry::uri()`
 * short-circuit to null, which Statamic treats as non-routable everywhere it
 * matters (the Stache URI index, `{{ url }}`, and front-end route resolution).
 * This is the idiomatic Statamic mechanism, with no bespoke controller or 404 guard.
 */
class PersonEntry extends Entry
{
    /**
     * Resolve the collection route for this entry, suppressing it when the
     * person's visibility level gives them no profile page.
     *
     * Returns null (no route, no URI, a 404) at every level but Full. An unset value
     * reads as Full, matching the field's default. Reads raw data via `get()` because
     * routes are resolved before augmentation.
     *
     * @return string|null The collection route template, or null when suppressed
     */
    #[\Override]
    public function route(): ?string
    {
        // A person below Full visibility is non-routable; everyone else
        // (including legacy entries with no stored value) keeps the default route.
        if (! PersonVisibility::for($this)->hasProfilePage()) {
            return null;
        }

        // Statamic's Entry::route() is untyped (it returns the collection's
        // route template string, or null for an un-routed collection); narrow
        // the mixed result to the declared string|null.
        $route = parent::route();

        return \is_string($route) ? $route : null;
    }
}
