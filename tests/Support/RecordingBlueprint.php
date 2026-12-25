<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Tests\Support;

use Statamic\Fields\Blueprint;

/**
 * A blueprint that records each field it is told to reconfigure and each field
 * it is asked for, and passes both on.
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
     * The handles looked up, in order.
     *
     * @var list<string>
     */
    public array $looked = [];

    /**
     * Record the handle, then return the field.
     *
     * @param  string  $handle  The field handle.
     * @return mixed What the parent returns.
     */
    #[\Override]
    public function field($handle)
    {
        $this->looked[] = (string) $handle;

        return parent::field($handle);
    }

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
