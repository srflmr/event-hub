<?php

namespace App\Http\Controllers;

use App\Models\TeamMember;
use App\Notifications\TeamInvitationDeclined;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TeamInvitationController extends Controller
{
    /**
     * Accept an invitation, so the participant can manage the events of the organizer.
     */
    public function accept(TeamMember $teamMember): RedirectResponse
    {
        Gate::authorize('answer', $teamMember);

        $teamMember->forceFill(['accepted_at' => now()])->save();

        return redirect()
            ->to(route('profile.edit').'#team')
            ->with('success', "Undangan diterima. Anda sekarang Anggota tim {$teamMember->organizer->name}.");
    }

    /**
     * Decline an invitation. The row is deleted, so the organizer can invite the participant again.
     */
    public function decline(Request $request, TeamMember $teamMember): RedirectResponse
    {
        Gate::authorize('answer', $teamMember);

        $teamMember->delete();
        $teamMember->organizer->notify(new TeamInvitationDeclined($request->user()));

        return redirect()->route('profile.edit')->with('success', 'Undangan ditolak.');
    }
}
