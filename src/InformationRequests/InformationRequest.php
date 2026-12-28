<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

/**
 * The record of one request for missing information sent to a person (UAMS-Web/aether-people#486).
 */
final readonly class InformationRequest
{
    /**
     * @param  string  $id  The request's own id. Ids sort in the order the requests were sent.
     * @param  string  $entryId  The `people` entry it is about.
     * @param  string  $by  The id of the user who sent it, or the empty string when not known.
     * @param  string  $at  When it was sent, as an ISO 8601 time.
     * @param  InformationRequestKind  $kind  Whether it is the first intake or a later request.
     * @param  InformationRequestState  $state  Where it stands.
     * @param  list<string>  $reminders  When each reminder was sent, as ISO 8601 times, oldest first.
     */
    public function __construct(
        public string $id,
        public string $entryId,
        public string $by,
        public string $at,
        public InformationRequestKind $kind,
        public InformationRequestState $state,
        public array $reminders = [],
    ) {}
}
