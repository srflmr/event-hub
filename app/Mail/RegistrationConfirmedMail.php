<?php

namespace App\Mail;

use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The registration confirmation email. The RegistrationConfirmed notification queues it, so it is
 * not queued again here.
 */
class RegistrationConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $recipient, public Event $event) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pendaftaran berhasil: {$this->event->title}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.registration-confirmed',
        );
    }
}
