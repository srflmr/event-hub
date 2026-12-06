<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\IndonesianDate;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * N4: tells registered and waitlisted participants that an event changed or was cancelled.
 *
 * The action points to Beranda until feature/event-browsing adds the public detail page.
 */
class EventChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public bool $cancelled) {}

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
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line($this->cancelled
                ? 'Penyelenggara membatalkan kegiatan berikut. Pendaftaran dan antrean Anda tidak berlaku lagi.'
                : 'Penyelenggara mengubah informasi kegiatan berikut. Periksa jadwal dan detail terbaru sebelum hadir.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line(IndonesianDate::range($this->event->starts_at, $this->event->ends_at))
            ->action('Buka Event Hub', route('home'));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'message' => $this->subject(),
        ];
    }

    /**
     * Get the subject, which is also the in-app message.
     */
    private function subject(): string
    {
        return ($this->cancelled ? 'Kegiatan dibatalkan: ' : 'Kegiatan diubah: ').$this->event->title;
    }
}
