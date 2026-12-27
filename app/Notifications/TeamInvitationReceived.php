<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a participant that an organizer invited them to its team.
 */
class TeamInvitationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $organizer) {}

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
            ->subject('Undangan Anggota tim: '.$this->organizer->name)
            ->greeting('Halo!')
            ->line('Anda diundang menjadi Anggota tim **'.MarkdownText::escape($this->organizer->name).'**.')
            ->line('Anggota tim ikut mengelola kegiatan penyelenggara tersebut.')
            ->action('Lihat undangan', route('profile.edit').'#team');
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'organizer_id' => $this->organizer->id,
            'message' => 'Undangan Anggota tim: '.$this->organizer->name,
        ];
    }
}
