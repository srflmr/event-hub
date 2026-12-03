<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\Faculty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the profile page of the logged-in user.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        // Only students choose a study program, so other accounts skip the query.
        $faculties = $user->participant_type === 'student'
            ? Faculty::with(['studyPrograms' => fn ($query) => $query->orderBy('name')])->orderBy('name')->get()
            : collect();

        return view('profile.edit', [
            'user' => $user,
            'faculties' => $faculties,
        ]);
    }

    /**
     * Update the editable data of the logged-in user.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return redirect()->route('profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }

    /**
     * Change the password of the logged-in user and keep them logged in.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        // A new remember token invalidates "remember me" cookies made with the old password.
        $request->user()->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('success', 'Kata sandi berhasil diubah.');
    }
}
