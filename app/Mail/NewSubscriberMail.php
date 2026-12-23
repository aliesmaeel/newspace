<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewSubscriberMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Subscription $subscription, public bool $addressChanged = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->addressChanged
            ? 'Updated address for the Legacy Journal'
            : 'New subscriber: send the Legacy Journal');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.new-subscriber');
    }
}
