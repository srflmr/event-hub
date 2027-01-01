<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\EventChange;
use App\Support\IndonesianDate;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells registered and waitlisted participants that an event changed or was cancelled.
 */
#[DeleteWhenMissingModels]
class EventChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $fields  the changed columns, empty for a cancelled event
     */
    public function __construct(public Event $event, public bool $cancelled, public array $fields = []) {}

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
            ->action('Lihat kegiatan', route('events.show', $this->event));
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
        if ($this->cancelled) {
            return 'Kegiatan dibatalkan: '.$this->event->title;
        }

        $summary = EventChange::summary($this->fields);

        return 'Kegiatan diubah: '.$this->event->title.($summary === null ? '' : " ({$summary})");
    }
}
