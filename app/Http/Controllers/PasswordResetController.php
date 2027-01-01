<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the form that requests a password reset link.
     */
    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Send a reset link without revealing whether the email is registered.
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
        ]);

        // The broker status is ignored on purpose, so every outcome looks the same.
        // A deactivated account counts as not found.
        Password::sendResetLink(['email' => Str::lower(trim($validated['email'])), 'deactivated_at' => null]);

        return back()->with('success', 'Tautan untuk membuat kata sandi baru dikirim ke email Anda.');
    }

    /**
     * Show the form that sets a new password.
     */
    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Set a new password with a valid reset token.
     */
    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $validated['email'] = Str::lower(trim($validated['email']));

        // A link sent before the deactivation stops working too.
        $status = Password::reset([...$validated, 'deactivated_at' => null], function (User $user, string $password) {
            DB::transaction(function () use ($user, $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Whoever knew the old password may have made a token.
                $user->tokens()->delete();

                // The reset link reached this inbox, which proves the user owns the email.
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }

                if ($user->role !== 'participant') {
                    $this->audit->record($user, 'user.password_reset', $user);
                }
            });

            event(new PasswordReset($user));
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('success', 'Kata sandi disimpan. Silakan masuk.');
        }

        // One message for every failure, so the form cannot reveal whether an email exists.
        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => __('passwords.token')]);
    }
}
