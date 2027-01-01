<?php

namespace App\Notifications;

use App\Mail\RegistrationConfirmedMail;
use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the participant that the registration succeeded.
 */
#[DeleteWhenMissingModels]
class RegistrationConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Laravel does not address a Mailable to the notifiable, so the recipient is set here.
     */
    public function toMail(object $notifiable): Mailable
    {
        return (new RegistrationConfirmedMail($notifiable, $this->event))->to($notifiable->email);
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'message' => 'Anda terdaftar: '.$this->event->title,
        ];
    }
}
