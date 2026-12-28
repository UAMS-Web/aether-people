<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Contracts;

use Statamic\Entries\Entry;

/**
 * Tells whether an entry holds everything publishing it requires (UAMS-Web/aether-people#486).
 *
 * The host binds it, because the blueprint check that applies the Control Panel's display conditions
 * is not part of this add-on.
 */
interface PublishingReadiness
{
    /**
     * Whether the entry passes its blueprint's validation, counting only the fields an editor would see.
     *
     * @param  Entry  $entry  The entry to check. It is not saved.
     */
    public function isReady(Entry $entry): bool;
}
