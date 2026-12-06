<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * N9: tells the owner of an account made by an admin how to set the first password.
 */
class AccountCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * The email contains no user-supplied data.
     */
    public function toMail(User $notifiable): MailMessage
    {
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        return (new MailMessage)
            ->subject('Akun Event Hub Anda telah dibuat')
            ->greeting('Halo!')
            ->line('Admin Event Hub telah membuat akun '.mb_strtolower($notifiable->role_label).' untuk email ini.')
            ->line('Klik tombol di bawah untuk membuat kata sandi akun Anda.')
            ->action('Buat kata sandi', $url)
            ->line('Tautan ini berlaku selama '.config('auth.passwords.users.expire').' menit.')
            ->line('Jika tautan sudah kedaluwarsa, minta admin mengirim ulang tautan atau buka halaman Lupa kata sandi di Event Hub.');
    }

    /**
     * The in-app copy never holds the token.
     *
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return ['message' => 'Akun Anda dibuat oleh admin Event Hub.'];
    }
}
