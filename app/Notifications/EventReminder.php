<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use App\Support\IndonesianDate;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Reminds a registered participant that an event starts soon.
 */
#[DeleteWhenMissingModels]
class EventReminder extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The start time the reminder was made for, to notice a change while it waits in the queue.
     */
    public string $startsAt;

    /**
     * @param  int  $hoursBefore  24 for the first reminder and 1 for the last one
     */
    public function __construct(public Event $event, public int $hoursBefore)
    {
        $this->startsAt = $event->starts_at->toDateTimeString();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Check again right before sending, because the queue may have been late.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        // The last reminder takes over 1 hour before the start.
        $sendBefore = $this->hoursBefore === 24 ? $this->event->starts_at->copy()->subHour() : $this->event->starts_at;

        return $this->event->cancelled_at === null
            && $this->event->starts_at->toDateTimeString() === $this->startsAt
            && now()->lt($sendBefore)
            && $this->event->registrations()->where('user_id', $notifiable->id)->where('status', 'registered')->exists();
    }

    /**
     * User text is escaped so it cannot add links or formatting to the email.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Halo!')
            ->line("Kegiatan berikut dimulai {$this->when()}.")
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
        return "Pengingat: {$this->event->title} dimulai {$this->when()}";
    }

    /**
     * Say when the event starts, counted from the moment the reminder is sent.
     */
    private function when(): string
    {
        if ($this->hoursBefore === 24) {
            return $this->event->starts_at->isToday() ? 'hari ini' : 'besok';
        }

        $minutes = (int) ceil(now()->diffInMinutes($this->event->starts_at));

        // The scheduler checks once a minute, so 59 minutes still counts as an hour.
        return $minutes >= 59 ? '1 jam lagi' : "{$minutes} menit lagi";
    }
}
