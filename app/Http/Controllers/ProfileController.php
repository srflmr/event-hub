<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\Faculty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
}
