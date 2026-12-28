<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

/**
 * Where a request for missing information stands (UAMS-Web/aether-people#486).
 */
enum InformationRequestState: string
{
    /** Sent, and waiting for the person's answer. */
    case Open = 'open';

    /** The person answered. */
    case Answered = 'answered';

    /** Still waiting, with its reminders stopped by an editor until they resume it. */
    case Paused = 'paused';

    /** Ended by an editor. */
    case Cancelled = 'cancelled';

    /** Every reminder was sent and none was answered. */
    case UsedUp = 'used_up';

    /**
     * Whether the request still waits for an answer, so that a second one would be a mistake.
     */
    public function isWaiting(): bool
    {
        return $this === self::Open || $this === self::Paused;
    }
}
