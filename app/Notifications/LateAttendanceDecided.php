<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells a participant how their late attendance submission ended.
 */
#[DeleteWhenMissingModels]
class LateAttendanceDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public LateAttendanceSubmission $submission) {}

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
        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line(match ($this->submission->status) {
                'approved' => 'Kehadiran Anda di kegiatan berikut sekarang tercatat.',
                'rejected' => 'Penyelenggara menolak kehadiran susulan Anda untuk kegiatan berikut.',
                'expired' => 'Masa ulasan kegiatan berikut berakhir sebelum kehadiran susulan Anda diputuskan.',
            })
            ->line('**'.MarkdownText::escape($this->event->title).'**');

        if ($this->submission->decision_note !== null) {
            $mail->line('Catatan penyelenggara: '.MarkdownText::escape($this->submission->decision_note));
        }

        return $mail->action('Lihat kegiatan', route('events.show', $this->event));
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
        return match ($this->submission->status) {
            'approved' => 'Kehadiran susulan disetujui: ',
            'rejected' => 'Kehadiran susulan ditolak: ',
            'expired' => 'Kehadiran susulan tidak diproses: ',
        }.$this->event->title;
    }
}
