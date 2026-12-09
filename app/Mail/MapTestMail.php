<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A real email sent from the live map so its journey can be watched: out to the recipient, and back in when they reply. */
class MapTestMail extends Mailable
{
    public function __construct(public string $replyAddress, public string $requestedBy) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('guard.from_address'), config('guard.company').' MailBosun'),
            replyTo: [new Address($this->replyAddress)],
            subject: 'MailBosun test: watch this email on the live map',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.map-test', with: ['replyAddress' => $this->replyAddress, 'requestedBy' => $this->requestedBy, 'company' => config('guard.company')]);
    }
}
