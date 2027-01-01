<?php

namespace App\Http\Controllers;

use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\TeamInvitationReceived;
use App\Services\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the team of the organizer: active members first, then open invitations.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', TeamMember::class);

        $members = $request->user()->teamMembers()
            ->with('member:id,name,email,role,participant_type,deactivated_at')
            ->orderByRaw('accepted_at IS NULL')
            ->latest()
            ->orderByDesc('id')
            ->get();

        return view('team.index', ['members' => $members]);
    }

    /**
     * Invite a participant to the team.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', TeamMember::class);

        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validate([
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
        ], [], ['email' => 'email peserta']);

        $organizer = $request->user();
        $participant = User::query()
            ->where('email', $validated['email'])
            ->where('role', 'participant')
            ->whereNotNull('email_verified_at')
            ->whereNull('deactivated_at')
            ->first();

        // One message for every account that cannot be invited, so the form says nothing about other accounts.
        if ($participant === null) {
            throw ValidationException::withMessages(['email' => 'Akun peserta dengan email ini tidak ditemukan.']);
        }

        $existing = $organizer->teamMembers()->whereBelongsTo($participant, 'member')->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'email' => $existing->accepted_at === null
                    ? 'Peserta ini sudah diundang.'
                    : 'Peserta ini sudah menjadi Anggota tim.',
            ]);
        }

        // The unique index stops a second invitation sent at the same moment.
        try {
            DB::transaction(function () use ($organizer, $participant): void {
                $invitation = $organizer->teamMembers()->create(['member_id' => $participant->id]);
                $this->audit->record($organizer, 'team_member.invited', $invitation, ['member_id' => $participant->id]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Peserta ini sudah diundang.']);
        }

        $participant->notify(new TeamInvitationReceived($organizer));

        return redirect()->route('team.index')->with('success', "Undangan dikirim ke {$participant->email}.");
    }

    /**
     * Remove an active member, or cancel an invitation that was not accepted yet.
     */
    public function destroy(Request $request, TeamMember $teamMember): RedirectResponse
    {
        Gate::authorize('delete', $teamMember);

        $active = $teamMember->accepted_at !== null;

        DB::transaction(function () use ($request, $teamMember, $active): void {
            $teamMember->delete();
            $this->audit->record($request->user(), $active ? 'team_member.removed' : 'team_member.invitation_cancelled', $teamMember, [
                'member_id' => $teamMember->member_id,
            ]);
        });

        return redirect()
            ->route('team.index')
            ->with('success', $active ? "{$teamMember->member->name} dikeluarkan dari tim." : 'Undangan dibatalkan.');
    }
}
