<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\MarkdownText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer account that a participant declined its team invitation.
 */
class TeamInvitationDeclined extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $participant) {}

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
            ->subject('Undangan ditolak: '.$this->participant->name)
            ->greeting('Halo!')
            ->line('**'.MarkdownText::escape($this->participant->name).'** menolak undangan menjadi Anggota tim.')
            ->action('Lihat Anggota tim', route('team.index'));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'participant_id' => $this->participant->id,
            'message' => 'Undangan ditolak: '.$this->participant->name,
        ];
    }
}
