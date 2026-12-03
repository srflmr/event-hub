<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\Faculty;
use App\Models\User;
use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    private const SEND_FAILED_MESSAGE = 'Email verifikasi belum terkirim. Coba kirim ulang beberapa saat lagi.';

    // Menampilkan form login
    public function showLogin(): View
    {
        return view('auth.login');
    }

    // Memproses login dengan email dan kata sandi
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => __('auth.failed')])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('verification.notice'));
        }

        return redirect()->intended(route('home'));
    }

    // Menampilkan form pendaftaran peserta beserta gambar CAPTCHA
    public function showRegister(Request $request): View
    {
        $captcha = (new CaptchaBuilder)->build();

        $request->session()->put('register_captcha_phrase', $captcha->getPhrase());

        return view('auth.register', [
            'captchaImage' => $captcha->inline(),
            'faculties' => Faculty::with(['studyPrograms' => fn ($query) => $query->orderBy('name')])->orderBy('name')->get(),
        ]);
    }

    // Mendaftarkan peserta baru, jenis peserta ditentukan dari domain email
    public function register(RegisterRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->except('captcha'));
        $user->role = 'participant';
        $user->participant_type = $request->participantType();
        $user->save();

        Auth::login($user);

        $request->session()->regenerate();

        if (! $this->sendVerificationEmail($user)) {
            return redirect()->route('verification.notice')->with('error', self::SEND_FAILED_MESSAGE);
        }

        return redirect()->route('verification.notice')
            ->with('success', 'Akun berhasil dibuat. Cek email Anda untuk verifikasi.');
    }

    // Menampilkan halaman pemberitahuan verifikasi email
    public function verificationNotice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return view('auth.verify-email');
    }

    // Memverifikasi email dari tautan bertanda tangan yang dikirim lewat email
    public function verifyEmail(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('home')->with('success', 'Email berhasil diverifikasi.');
    }

    // Mengirim ulang tautan verifikasi ke email pengguna
    public function resendVerification(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        if (! $this->sendVerificationEmail($request->user())) {
            return redirect()->route('verification.notice')->with('error', self::SEND_FAILED_MESSAGE);
        }

        return back()->with('success', 'Tautan verifikasi baru telah dikirim ke email Anda.');
    }

    // Mengeluarkan pengguna dan mengakhiri sesi
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Anda telah keluar.');
    }

    // Mengirim email verifikasi; detail kegagalan dicatat lewat report(), tidak ditampilkan
    private function sendVerificationEmail(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $e) {
            report($e);

            return false;
        }

        return true;
    }
}
