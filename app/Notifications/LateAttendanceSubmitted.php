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
 * Tells the organizer and its team that a participant sent proof of late attendance.
 */
#[DeleteWhenMissingModels]
class LateAttendanceSubmitted extends Notification implements ShouldQueue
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
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line('**'.MarkdownText::escape($this->participant->name).'** mengajukan kehadiran susulan untuk kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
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
        return 'Pengajuan kehadiran susulan: '.$this->event->title;
    }
}
