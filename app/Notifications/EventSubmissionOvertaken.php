<?php

namespace App\Notifications;

use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer and its team that a newer submission or an admin changed fields of a waiting submission.
 */
class EventSubmissionOvertaken extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $fields  labels of the fields that were taken out
     */
    public function __construct(public int $eventId, public string $eventTitle, public array $fields, public bool $byAdmin) {}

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
            ->line('Isian berikut dihapus dari pengajuan perubahan **'.MarkdownText::escape($this->eventTitle).'** karena sudah diubah oleh '
                .($this->byAdmin ? 'admin' : 'pengajuan yang lebih baru').':')
            ->line(implode(', ', $this->fields).'.')
            ->action('Lihat pengajuan', route('manage.events.submissions', $this->eventId));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return ['event_id' => $this->eventId, 'message' => $this->subject()];
    }

    /**
     * Get the subject, which is also the in-app message.
     */
    private function subject(): string
    {
        return 'Isian pengajuan diubah: '.$this->eventTitle;
    }
}
