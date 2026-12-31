<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Lenses;

use Statamic\Entries\Entry;

/**
 * The address Live Preview opens for a person through a lens (UAMS-Web/aether-people#552).
 *
 * A lens on one site opens there. A lens on several sites (`academic`, `institutional`) opens on the first site whose
 * gate admits the person, so the preview shows the department site that lists them, and on the first site when none
 * does. Only a lens on several sites runs a gate, so opening the editor costs nothing for the rest.
 */
final readonly class LensPreviewAddress
{
    public function __construct(
        private LensSites $lensSites,
        private PublicPageAvailability $availability,
    ) {}

    /**
     * The full address, or an empty string when the lens is active on no site or the person has no slug.
     */
    public function url(LensDescriptor $descriptor, Entry $person): string
    {
        $sites = $this->lensSites->active($descriptor);

        if ($sites === []) {
            return '';
        }

        $chosen = $sites[0];

        if (\count($sites) > 1) {
            foreach ($sites as $site) {
                if ($this->availability->passesGate($descriptor, $person, $site)) {
                    $chosen = $site;

                    break;
                }
            }
        }

        return $this->lensSites->address($descriptor, $chosen, $person->slug()) ?? '';
    }
}
