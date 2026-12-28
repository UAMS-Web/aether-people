<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The email that asks a person for the information missing from their profile (UAMS-Web/aether-people#486).
 *
 * It holds no personal data beyond the person's name, and it is not queued, so a failed send reaches
 * the editor who started it.
 */
class InformationRequestMail extends Mailable
{
    /**
     * @param  string  $personName  The person's name, or the empty string when the entry has none.
     * @param  string  $formUrl  The address of the form.
     */
    public function __construct(
        public string $personName,
        public string $formUrl,
    ) {}

    /**
     * The subject. The sender is the site's own default.
     */
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Please complete your UAMS profile');
    }

    /**
     * The message, as HTML and as plain text.
     */
    public function content(): Content
    {
        return new Content(
            view: 'aether-people::emails.information_request',
            text: 'aether-people::emails.information_request_text',
        );
    }
}
