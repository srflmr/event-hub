<?php

namespace App\Notifications;

use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer and its team that waiting submissions ended without a decision.
 */
class EventSubmissionsClosed extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Holds values instead of the models, because the event may be deleted.
     *
     * @param  list<string>  $types  labels of the closed submissions
     * @param  string  $reason  cancelled, deleted or started
     */
    public function __construct(public int $eventId, public string $eventTitle, public array $types, public string $reason) {}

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
        $reason = match ($this->reason) {
            'cancelled' => 'kegiatan dibatalkan',
            'deleted' => 'kegiatan dihapus',
            'started' => 'waktu mulai kegiatan sudah lewat',
        };

        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line('Pengajuan untuk **'.MarkdownText::escape($this->eventTitle)."** tidak diproses karena {$reason}.")
            ->line('Jenis pengajuan: '.implode(', ', $this->types).'.');

        // A deleted event has no page to open.
        return $this->reason === 'deleted'
            ? $mail
            : $mail->action('Lihat pengajuan', route('manage.events.submissions', $this->eventId));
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
        return 'Pengajuan tidak diproses: '.$this->eventTitle;
    }
}
