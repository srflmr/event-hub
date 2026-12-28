<?php

namespace App\Providers;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Policies\EventPolicy;
use App\Policies\RegistrationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(Registration::class, RegistrationPolicy::class);

        Model::preventLazyLoading(! app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        // A new or read notification changes the number in the navbar.
        DatabaseNotification::saved(fn (DatabaseNotification $notification) => User::forgetUnreadCount((int) $notification->notifiable_id));

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('profile-password', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->user()->id);
        });

        RateLimiter::for('password-email', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('admin-accounts', function (Request $request) {
            return Limit::perMinute(6)->by((string) $request->user()->id);
        });

        RateLimiter::for('admin-submissions', function (Request $request) {
            return Limit::perMinute(30)->by((string) $request->user()->id);
        });

        RateLimiter::for('manage-events', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->user()->id);
        });

        RateLimiter::for('team', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->user()->id);
        });

        RateLimiter::for('registrations', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->user()->id);
        });

        RateLimiter::for('attendance', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->user()->id);
        });

        RateLimiter::for('late-attendance', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->user()->id);
        });

        // Managers record a queue of people at the door, so this allows about one a second.
        RateLimiter::for('record-attendance', function (Request $request) {
            return Limit::perMinute(60)->by((string) $request->user()->id);
        });

        RateLimiter::for('reviews', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->user()->id);
        });

        // Creating a token asks for the password, so this also slows down guessing it.
        RateLimiter::for('api-tokens', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->user()->id);
        });

        // Counted per token, and per IP address without a valid token. Changing data has its own, lower limit.
        RateLimiter::for('api', function (Request $request) {
            $token = $request->user('sanctum')?->currentAccessToken();
            $client = $token === null ? 'ip:'.$request->ip() : 'token:'.$token->id;

            return $request->isMethodSafe()
                ? Limit::perMinute(60)->by('read|'.$client)
                : Limit::perMinute(20)->by('write|'.$client);
        });

        // Indonesian verification email. It contains no user-supplied data.
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage)
                ->subject('Verifikasi alamat email Event Hub')
                ->greeting('Halo!')
                ->line('Klik tombol di bawah untuk memverifikasi alamat email Anda di Event Hub.')
                ->action('Verifikasi email', $url)
                ->line('Tautan ini berlaku selama '.config('auth.verification.expire', 60).' menit.')
                ->line('Jika Anda tidak membuat akun Event Hub, abaikan email ini.');
        });

        // Indonesian password reset email. It contains no user-supplied data.
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject('Atur ulang kata sandi Event Hub')
                ->greeting('Halo!')
                ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Event Hub Anda.')
                ->action('Atur ulang kata sandi', $url)
                ->line('Tautan ini berlaku selama '.config('auth.passwords.users.expire').' menit.')
                ->line('Jika Anda tidak meminta atur ulang kata sandi, abaikan email ini.');
        });

        Password::defaults(function () {
            $rule = Password::min(15)->max(64);

            return app()->runningUnitTests() ? $rule : $rule->uncompromised();
        });
    }
}
