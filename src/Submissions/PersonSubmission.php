<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Submissions;

/**
 * One set of changes a person sent in for their `people` entry (UAMS-Web/uams-statamic#283).
 */
final readonly class PersonSubmission
{
    /**
     * @param  string  $id  The submission's own id. Ids sort in the order the submissions arrived.
     * @param  string  $entryId  The `people` entry it is for.
     * @param  string  $by  The id of the user who sent it, or the empty string when not known.
     * @param  string  $at  When it arrived, as an ISO 8601 time.
     * @param  bool  $held  True while it waits to go into a working copy, false once it sits in the open one.
     * @param  array<string, mixed>  $values  The submitted values, as the entry stores them.
     */
    public function __construct(
        public string $id,
        public string $entryId,
        public string $by,
        public string $at,
        public bool $held,
        public array $values,
    ) {}

    /**
     * The same submission, now in the entry's working copy.
     *
     * It keeps the values, since restoring an old revision writes over the working copy.
     */
    public function placed(): self
    {
        return new self($this->id, $this->entryId, $this->by, $this->at, false, $this->values);
    }
}
