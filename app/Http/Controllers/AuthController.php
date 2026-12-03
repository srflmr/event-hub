<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\Faculty;
use App\Models\User;
use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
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

        return redirect()->route('home')->with('success', 'Akun berhasil dibuat.');
    }

    // Mengeluarkan pengguna dan mengakhiri sesi
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Anda telah keluar.');
    }
}
