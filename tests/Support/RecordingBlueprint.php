<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Tests\Support;

use Statamic\Fields\Blueprint;

/**
 * A blueprint that records each field it is told to reconfigure, and passes
 * the change on.
 */
class RecordingBlueprint extends Blueprint
{
    /**
     * The handles written to, in order.
     *
     * @var list<string>
     */
    public array $written = [];

    /**
     * Record the handle, then merge the config into the field.
     *
     * @param  mixed  $handle  The field handle.
     * @param  mixed  $config  The config to merge.
     * @return mixed What the parent returns.
     */
    #[\Override]
    public function ensureFieldHasConfig($handle, $config)
    {
        if (\is_string($handle)) {
            $this->written[] = $handle;
        }

        return parent::ensureFieldHasConfig($handle, $config);
    }
}
