<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\IndonesianDate;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells eligible participants about a new event.
 */
#[DeleteWhenMissingModels]
class EventPublished extends Notification implements ShouldQueue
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
     * User text is escaped so it cannot add links or formatting to the email.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $event = $this->event->loadMissing('organizer');

        return (new MailMessage)
            ->subject('Kegiatan baru: '.$event->title)
            ->greeting('Halo!')
            ->line(MarkdownText::escape($event->organizer->name).' membuat kegiatan baru yang terbuka untuk Anda:')
            ->line('**'.MarkdownText::escape($event->title).'**')
            ->line(IndonesianDate::range($event->starts_at, $event->ends_at))
            ->line('Pendaftaran ditutup '.IndonesianDate::longWithTime($event->registration_closes_at).'.')
            ->action('Lihat kegiatan', route('events.show', $this->event));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'message' => 'Kegiatan baru: '.$this->event->title,
        ];
    }
}
