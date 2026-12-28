<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\People\Contracts\PublishingReadiness;
use UAMSWeb\Aether\People\Mail\InformationRequestMail;
use UAMSWeb\Aether\People\Support\PersonVisibility;

/**
 * Asks a person by email for the information missing from their `people` entry, and records that it
 * asked (UAMS-Web/aether-people#486).
 */
class InformationRequests
{
    /** The field holding the address Workday gives for the person, which no public output shows. */
    private const string ADDRESS_FIELD = 'uams_email';

    /** How long, in seconds, one send may hold a person's lock. Longer than a mail server's timeout. */
    private const int LOCK_SECONDS = 120;

    public function __construct(
        private readonly InformationRequestStore $store,
        private readonly PublishingReadiness $readiness,
    ) {}

    /**
     * The address of the form the email links to, or null while the host has none.
     */
    public static function formUrl(): ?string
    {
        $url = config('people.information_request_url');

        return \is_string($url) && trim($url) !== '' ? trim($url) : null;
    }

    /**
     * The address a reply goes to, or null while the site sets none, which leaves it to the default sender.
     *
     * @throws InformationRequestRefused When the setting holds something that is not an email address
     */
    public static function replyTo(): ?string
    {
        $address = config('people.information_request_reply_to');

        if ($address === null || (\is_string($address) && trim($address) === '')) {
            return null;
        }

        if (! \is_string($address) || filter_var(trim($address), FILTER_VALIDATE_EMAIL) === false) {
            throw new InformationRequestRefused("This site's reply address for these emails is not an email address. Ask an administrator to correct `people.information_request_reply_to`.");
        }

        return trim($address);
    }

    /**
     * Send a person one request and record it.
     *
     * @param  Entry  $entry  The person, on any site.
     * @param  string  $by  The id of the user sending it, or the empty string when not known.
     *
     * @throws InformationRequestRefused When the person cannot be asked, with the reason
     */
    public function send(Entry $entry, string $by): InformationRequest
    {
        // One person has one record, whichever site's entry the request was started from
        /** @var Entry $person */
        $person = $entry->root();
        $id = $person->id();

        if (! \is_string($id)) {
            throw new InformationRequestRefused('Save this person before asking them for information.');
        }

        // Two clicks at once must not both find that nothing was sent yet
        $lock = Cache::lock("aether-people.information-request.{$id}", self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new InformationRequestRefused('A request to this person is already being sent.');
        }

        try {
            return $this->sendLocked($person, $id, $by);
        } finally {
            $lock->release();
        }
    }

    /**
     * Check that the person may be asked, then record and send the request.
     *
     * @throws InformationRequestRefused When the person cannot be asked, with the reason
     */
    private function sendLocked(Entry $person, string $id, string $by): InformationRequest
    {
        $url = self::formUrl()
            ?? throw new InformationRequestRefused('This site has no form for people to fill in yet.');

        // Checked before anything is recorded, so a wrong setting leaves no request behind
        $replyTo = self::replyTo();

        // A withheld person is asked for nothing (UAMS-Web/uams-statamic-archive#3144)
        if (! PersonVisibility::for($person)->isReferenced()) {
            throw new InformationRequestRefused('This person is withheld from the public site, so they are not asked for information.');
        }

        // The public contact address is the person's to publish, and is never written to in its place
        $address = $person->get(self::ADDRESS_FIELD);
        if (! \is_string($address) || trim($address) === '') {
            throw new InformationRequestRefused('This person has no UAMS email address, so there is nowhere to send the request.');
        }

        $kind = $this->nextKind($person, $id);

        $request = new InformationRequest(
            strtolower((string) Str::ulid()),
            $id,
            $by,
            now()->toIso8601String(),
            $kind,
            InformationRequestState::Open,
        );

        // Recorded first, so a request that cannot be recorded is never sent
        $this->store->put($request);

        try {
            Mail::to(trim($address))->send(new InformationRequestMail(self::name($person), $url, $replyTo));
        } catch (\Throwable $throwable) {
            $this->store->forget($request);
            report($throwable);

            throw new InformationRequestRefused('The email could not be sent, so no request was recorded. Try again later.', previous: $throwable);
        }

        return $request;
    }

    /**
     * Whether the next request is the first intake or a later one, refusing one that is not due.
     *
     * @throws InformationRequestRefused When a request is waiting, or a first intake is not needed
     */
    private function nextKind(Entry $person, string $id): InformationRequestKind
    {
        try {
            $states = array_map(static fn (InformationRequest $request): InformationRequestState => $request->state, $this->store->forEntry($id));
        } catch (\JsonException|\ValueError $exception) {
            report($exception);

            throw new InformationRequestRefused('The record of earlier requests to this person cannot be read. Ask an administrator to check it.', previous: $exception);
        }

        foreach ($states as $state) {
            if ($state->isWaiting()) {
                throw new InformationRequestRefused('This person was already asked, and has not answered yet.');
            }
        }

        // Someone who answered before is past the first intake, whether or not they are published
        // A loose comparison of two enum cases is true only for the same case, so strict and loose agree.
        // owner: @joshdaugherty, review: 2027-01-27
        // @pest-mutate-ignore: TrueToFalse
        if (\in_array(InformationRequestState::Answered, $states, true)) {
            return InformationRequestKind::Later;
        }

        if ($person->published()) {
            throw new InformationRequestRefused('This person is already published. The first request goes only to an unpublished person.');
        }

        if ($this->readiness->isReady($person)) {
            throw new InformationRequestRefused('This person already has everything needed to publish.');
        }

        return InformationRequestKind::FirstIntake;
    }

    /**
     * The person's name, as the entry's title shows it.
     */
    private static function name(Entry $person): string
    {
        $title = $person->value('title');

        return \is_string($title) ? trim($title) : '';
    }
}
