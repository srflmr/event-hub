<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\IndonesianDate;
use App\Support\IndonesianList;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells a participant in the waitlist that a seat became free and is now theirs.
 */
#[DeleteWhenMissingModels]
class SeatReceived extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $conflicts  titles of the participant's events at the same time
     */
    public function __construct(public Event $event, public array $conflicts = []) {}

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
            ->line('Anda sekarang terdaftar di kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line(IndonesianDate::range($this->event->starts_at, $this->event->ends_at));

        if ($this->conflicts !== []) {
            $mail->line('Jadwalnya bentrok dengan '.IndonesianList::join(array_map(MarkdownText::escape(...), $this->conflicts)).'.');
        }

        if ($this->event->registrationCancellable()) {
            $mail->line('Pendaftaran bisa dibatalkan di halaman detail kegiatan sampai '.IndonesianDate::longWithTime($this->event->registration_cancel_until).'.');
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
        return 'Anda mendapat kursi: '.$this->event->title;
    }
}
