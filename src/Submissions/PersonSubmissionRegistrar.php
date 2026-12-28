<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Submissions;

use Illuminate\Support\Facades\Event;
use Statamic\Events\EntryDeleted;
use Statamic\Events\RevisionDeleted;

/**
 * Registers what clears a person's finished submissions (UAMS-Web/uams-statamic#283).
 *
 * Called from the service provider's `bootAddon()`. The listeners sit outside `src/Listeners`, so the
 * provider layer flag cannot switch them off and leave submissions marked as waiting.
 */
class PersonSubmissionRegistrar
{
    /**
     * Listen for a deleted working copy and a deleted entry.
     */
    public function register(): void
    {
        Event::listen(RevisionDeleted::class, ForgetFinishedSubmissions::class.'@handleRevisionDeleted');
        Event::listen(EntryDeleted::class, ForgetFinishedSubmissions::class.'@handleEntryDeleted');
    }
}
