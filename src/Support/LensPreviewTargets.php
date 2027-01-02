<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\People\Lenses\LensPreviewAddress;
use UAMSWeb\Aether\People\Lenses\LensSites;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

/**
 * Adds a Live Preview target to the `people` collection for each lens (UAMS-Web/aether-people#552).
 *
 * The targets are Statamic's own, so the Control Panel's Live Preview menu lists them after the "Entry" target with no
 * Control Panel code of ours. Each is labeled with the lens's name and opens the address
 * {@see LensPreviewAddress} gives. Statamic parses a target's format with the entry's own values, and keeps tags out of
 * it, so the address is a value computed on the entry, `lens_preview_url_<handle>`, that the format names. The value is
 * read only when a target is resolved. A lens that is active on no site has no page and no target. Called where the
 * lens routes are registered, so a lens another add-on registers for its routes has a target.
 */
final readonly class LensPreviewTargets
{
    public function __construct(
        private PeopleLensRegistry $registry,
        private LensSites $lensSites,
        private LensPreviewAddress $address,
    ) {}

    /**
     * Add one target per lens that is active on a site.
     */
    public function register(): void
    {
        $targets = [];

        foreach ($this->registry->all() as $descriptor) {
            if ($this->lensSites->active($descriptor) === []) {
                continue;
            }

            $field = 'lens_preview_url_'.\preg_replace('/[^a-zA-Z0-9_]/', '_', $descriptor->handle);

            Collection::computed(PeopleCollection::handle(), $field, fn (Entry $entry): string => $this->address->url($descriptor, $entry));

            $targets[] = [
                'label' => $descriptor->displayName(),
                // Statamic refreshes a target by default, so no `refresh` key is needed
                'format' => '{'.$field.'}',
            ];
        }

        if ($targets !== []) {
            Collection::addPreviewTargets(PeopleCollection::handle(), $targets);
        }
    }
}
