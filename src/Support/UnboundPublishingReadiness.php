<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\Contracts\PublishingReadiness;

/**
 * The default binding for `PublishingReadiness`, which refuses by name (UAMS-Web/aether-people#486).
 */
final class UnboundPublishingReadiness implements PublishingReadiness
{
    /**
     * Refuse: no host binding supplies the check.
     *
     * @throws MissingHostBindingException Always
     */
    public function isReady(Entry $entry): bool
    {
        throw MissingHostBindingException::forContract(PublishingReadiness::class);
    }
}
