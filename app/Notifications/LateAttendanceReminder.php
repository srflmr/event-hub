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
 * Reminds the organizer and its team to decide on late attendance before the review period ends.
 */
class LateAttendanceReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public int $pending) {}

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
            ->line("Ada {$this->pending} pengajuan kehadiran susulan yang belum diputuskan untuk kegiatan berikut.")
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line('Putuskan sebelum masa ulasan berakhir pada '.IndonesianDate::longWithTime($this->event->review_closes_at).'. Setelah itu, statusnya menjadi Tidak diproses.')
            ->action('Periksa pengajuan', route('manage.events.late-attendance', $this->event));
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
        return 'Pengajuan kehadiran susulan belum diputuskan: '.$this->event->title;
    }
}
