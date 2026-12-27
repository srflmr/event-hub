<?php

namespace App\Notifications;

use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the admins that an organizer or team member submitted something about an event.
 */
class EventSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Holds values instead of the models, because the event can be deleted before the email is sent.
     */
    public function __construct(public int $eventId, public string $eventTitle, public string $type, public string $submitterName) {}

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
        $action = match ($this->type) {
            'create' => 'kegiatan baru',
            'update' => 'perubahan kegiatan',
            'cancel' => 'pembatalan kegiatan',
            'delete' => 'penghapusan kegiatan',
        };

        return (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line(MarkdownText::escape($this->submitterName)." mengajukan {$action}:")
            ->line('**'.MarkdownText::escape($this->eventTitle).'**')
            ->action('Periksa pengajuan', route('admin.event-submissions.show', $this->eventId));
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
        $type = match ($this->type) {
            'create' => 'Kegiatan baru',
            'update' => 'Perubahan',
            'cancel' => 'Pembatalan',
            'delete' => 'Penghapusan',
        };

        return "{$type} menunggu persetujuan: {$this->eventTitle}";
    }
}
