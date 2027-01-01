<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tells a participant that the waitlist was emptied, so there is no seat for them.
 */
#[DeleteWhenMissingModels]
class WaitlistEmptied extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  bool  $deadlinePassed  emptied because registration closed, not by a manager of the event
     */
    public function __construct(public Event $event, public bool $deadlinePassed) {}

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
            ->line($this->deadlinePassed
                ? 'Batas pendaftaran kegiatan berikut sudah lewat, jadi antreannya dikosongkan.'
                : 'Penyelenggara mengosongkan antrean kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line('Anda tidak mendapat kursi di kegiatan ini.')
            ->action('Lihat kegiatan', route('events.show', $this->event));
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
        return 'Antrean dikosongkan: '.$this->event->title;
    }
}
