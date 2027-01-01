<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells the organizer and its active team members that a participant registered.
 */
#[DeleteWhenMissingModels]
class RegistrationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public User $participant) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * User text is escaped so it cannot add links or formatting to the email.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pendaftar baru: '.$this->event->title)
            ->greeting('Halo!')
            ->line('Ada peserta baru yang mendaftar kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line('Pendaftar: '.MarkdownText::escape($this->participant->name))
            ->action('Lihat pendaftar', route('manage.events.registrations', $this->event));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'message' => 'Pendaftar baru: '.$this->event->title,
        ];
    }
}
