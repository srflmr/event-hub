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
 * Reminds a registered participant that an event starts soon.
 */
class EventReminder extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $when  when the event starts, such as "besok" or "1 jam lagi"
     */
    public function __construct(public Event $event, public string $when) {}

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
            ->line("Kegiatan berikut dimulai {$this->when}.")
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line(IndonesianDate::range($this->event->starts_at, $this->event->ends_at))
            ->line($this->event->format === 'online' ? 'Online' : MarkdownText::escape($this->event->location));

        if ($this->event->format !== 'offline') {
            // The link itself stays on the detail page, where only registered participants see it.
            $mail->line('Tautan kegiatan ada di halaman detail kegiatan.');
        }

        $mail->action('Lihat kegiatan', route('events.show', $this->event));

        return $this->event->registrationCancellable()
            ? $mail->line('Pendaftaran bisa dibatalkan di halaman detail kegiatan sampai '.IndonesianDate::longWithTime($this->event->registration_cancel_until).'.')
            : $mail;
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
        return "Pengingat: {$this->event->title} dimulai {$this->when}";
    }
}
