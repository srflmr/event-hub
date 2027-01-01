<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\Faculty;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the profile page of the logged-in user.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        // Only students choose a study program, so other accounts skip the query.
        $faculties = $user->participant_type === 'student'
            ? Faculty::studyProgramOptions()
            : [];

        $teams = $user->teamMemberships()->with('organizer:id,name,deactivated_at')->latest()->orderByDesc('id')->get();

        return view('profile.edit', [
            'user' => $user,
            'faculties' => $faculties,
            // An invitation of a deactivated organizer cannot be answered until the account is active again.
            'invitations' => $teams->whereNull('accepted_at')->whereNull('organizer.deactivated_at'),
            'memberships' => $teams->whereNotNull('accepted_at'),
        ]);
    }

    /**
     * Update the editable data of the logged-in user.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $user->update($request->validated());

            if ($user->role !== 'participant') {
                $this->audit->recordChanges($user, 'user.profile_updated', $user);
            }
        });

        return redirect()->route('profile.edit')->with('success', 'Perubahan disimpan.');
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

        $user = $request->user();

        DB::transaction(function () use ($user, $validated): void {
            // A new remember token invalidates "remember me" cookies made with the old password.
            $user->forceFill([
                'password' => $validated['password'],
                'remember_token' => Str::random(60),
            ])->save();

            // Whoever knew the old password may have made a token.
            $user->tokens()->delete();

            if ($user->role !== 'participant') {
                $this->audit->record($user, 'user.password_changed', $user);
            }
        });

        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('success', 'Kata sandi disimpan.');
    }
}
