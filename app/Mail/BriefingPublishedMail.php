<?php

namespace App\Mail;

use App\Models\Briefing;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BriefingPublishedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Briefing $briefing) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your monthly industry briefing: ' . $this->briefing->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.briefing-published');
    }
}
