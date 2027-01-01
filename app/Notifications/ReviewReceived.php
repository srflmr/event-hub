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
 * Tells the organizer and its team about a new review, without its rating or text, because the reviewer can still
 * change or delete it.
 */
#[DeleteWhenMissingModels]
class ReviewReceived extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string|null  $reviewer  the name of the reviewer, or null for an anonymous review
     */
    public function __construct(public Event $event, public ?string $reviewer) {}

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
            ->line('Ada ulasan baru untuk kegiatan berikut.')
            ->line('**'.MarkdownText::escape($this->event->title).'**')
            ->line('Pengulas: '.MarkdownText::escape($this->reviewer ?? 'Anonim'))
            ->action('Lihat ulasan', route('manage.events.reviews', $this->event));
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
        return 'Ulasan baru: '.$this->event->title;
    }
}
