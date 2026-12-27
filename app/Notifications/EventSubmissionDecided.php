<?php

namespace App\Notifications;

use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer and its team what an admin decided. Changes approved together give one notification.
 */
class EventSubmissionDecided extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Holds values instead of the models, because an approved deletion removes the event.
     */
    public function __construct(
        public int $eventId,
        public string $eventTitle,
        public string $type,
        public bool $approved,
        public ?string $note = null,
    ) {}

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
        $title = '**'.MarkdownText::escape($this->eventTitle).'**';
        $decision = $this->approved ? 'disetujui' : 'ditolak';
        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line(match ($this->type) {
                'create' => "Kegiatan {$title} {$decision} admin.",
                'update' => "Perubahan {$title} {$decision} admin.",
                'cancel' => "Pembatalan {$title} {$decision} admin.",
                'delete' => "Penghapusan {$title} {$decision} admin.",
            });

        if ($this->note !== null) {
            $mail->line('Catatan admin: '.MarkdownText::escape($this->note));
        }

        // A deleted event has no page to open.
        return $this->type === 'delete' && $this->approved
            ? $mail
            : $mail->action('Lihat kegiatan', route('manage.events.show', $this->eventId));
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
            'create' => 'Kegiatan',
            'update' => 'Perubahan',
            'cancel' => 'Pembatalan',
            'delete' => 'Penghapusan',
        };

        return $type.($this->approved ? ' disetujui: ' : ' ditolak: ').$this->eventTitle;
    }
}
