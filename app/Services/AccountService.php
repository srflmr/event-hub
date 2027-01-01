<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The rules for deactivating an account and activating it again. No data of the account is deleted.
 */
class AccountService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly RegistrationService $registrations,
    ) {}

    /**
     * Deactivate the account, revoke its API tokens and give its upcoming seats to others.
     *
     * EnsureAccountIsActive ends the sessions of the account with their next request.
     */
    public function deactivate(User $actor, User $account): void
    {
        DB::transaction(function () use ($actor, $account): void {
            // Both accounts are locked, so two admins cannot deactivate each other at the same time.
            $users = User::whereKey([$actor->id, $account->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $account = $users[$account->id];
            Gate::forUser($users[$actor->id])->authorize('deactivate', $account);

            $account->forceFill([
                'deactivated_at' => now(),
                // A browser that kept the account logged in must ask for the password again.
                'remember_token' => Str::random(60),
            ])->save();
            $account->tokens()->delete();

            $this->audit->record($actor, 'user.deactivated', $account, $this->registrations->withdraw($account));
        });
    }

    /**
     * Activate the account again. Withdrawn registrations and revoked tokens do not come back.
     */
    public function reactivate(User $actor, User $account): void
    {
        DB::transaction(function () use ($actor, $account): void {
            $account = User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('reactivate', $account);

            // A session from before the deactivation that made no request since then would work again.
            DB::table(config('session.table'))->where('user_id', $account->id)->delete();

            $account->forceFill(['deactivated_at' => null])->save();
            $this->audit->record($actor, 'user.reactivated', $account);
        });
    }
}
