<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells a participant that their review is gone, because an admin cancelled their attendance.
 */
#[DeleteWhenMissingModels]
class ReviewDeleted extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line('Admin membatalkan kehadiran Anda di kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line('Ulasan Anda untuk kegiatan ini ikut dihapus.')
            ->action('Lihat kegiatan', route('events.show', $this->event));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return ['event_id' => $this->event->id, 'message' => $this->subject()];
    }

    /**
     * Get the subject, which is also the in-app message.
     */
    private function subject(): string
    {
        return 'Ulasan dihapus: '.$this->event->title;
    }
}
