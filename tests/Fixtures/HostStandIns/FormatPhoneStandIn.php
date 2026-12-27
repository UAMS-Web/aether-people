<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Tests\Fixtures\HostStandIns;

use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;

/**
 * A stand-in for the host's `format_phone` modifier, which the profile templates call.
 *
 * It keeps the one property the template tests read: text that is not a telephone number comes back as it is.
 */
final class FormatPhoneStandIn extends Modifier
{
    /**
     * Return the text as it is.
     *
     * @param  mixed  $value  The telephone number.
     * @param  array<int|string, mixed>  $params  Unused.
     * @param  array<int|string, mixed>  $context  Unused.
     * @return string The text.
     */
    public function index(mixed $value, array $params, array $context): string
    {
        $phone = $value instanceof Value ? $value->value() : $value;

        return is_scalar($phone) ? (string) $phone : '';
    }
}
