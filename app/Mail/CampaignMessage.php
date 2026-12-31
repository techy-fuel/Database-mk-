<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class CampaignMessage extends Mailable
{
    public function __construct(private readonly string $title, private readonly string $text, private readonly string $language, private readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function headers(): Headers
    {
        // Lets the mail program show its own "unsubscribe" button (RFC 8058).
        return new Headers(text: ['List-Unsubscribe' => "<$this->link>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function content(): Content
    {
        $with = ['text' => $this->text, 'language' => $this->language, 'link' => $this->link];

        return new Content(view: 'mail.campaign', text: 'mail.campaign-text', with: $with);
    }
}
