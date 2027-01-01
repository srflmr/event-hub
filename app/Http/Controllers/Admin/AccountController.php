<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Services\AccountService;
use App\Services\AuditLogService;
use App\Support\SearchTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly AccountService $accounts,
    ) {}

    /**
     * Show every account with search, filters and the form that creates one.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['admin', 'organizer', 'participant'])],
            'participant_type' => ['nullable', Rule::in(['student', 'staff', 'public'])],
        ], [], ['search' => 'cari', 'role' => 'peran', 'participant_type' => 'jenis peserta']);

        $users = User::query()
            ->when($filters['search'] ?? null, function ($query, string $search) {
                // Grouped so the OR never escapes the other filters.
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', SearchTerm::contains($search))
                        ->orWhere('email', 'like', SearchTerm::contains($search));
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->when($filters['participant_type'] ?? null, fn ($query, string $type) => $query->where('participant_type', $type))
            // The dialog tells the admin what the deactivation cancels.
            ->withCount([
                'registrations as cancellable_registrations_count' => fn ($query) => $query->withdrawable()->where('status', 'registered'),
                'registrations as waitlist_places_count' => fn ($query) => $query->withdrawable()->where('status', 'waitlisted'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.accounts.index', [
            'users' => $users,
            'filters' => $filters,
            'activeFilterCount' => count(array_filter($filters, fn ($value) => $value !== null && $value !== '')),
        ]);
    }

    /**
     * Create an organizer or admin account and email the owner a set-password link.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validateWithBag('createAccount', [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['bail', 'required', 'string', 'max:255', 'email', 'ends_with:@dummyuniversity.ac.id', 'unique:users,email'],
            'role' => ['required', Rule::in(['organizer', 'admin'])],
        ], ['email.ends_with' => 'Email harus memakai domain @dummyuniversity.ac.id.'], ['name' => 'nama', 'email' => 'email', 'role' => 'peran']);

        $user = DB::transaction(function () use ($request, $validated) {
            // The owner sets the real password through the emailed link; nobody knows this one.
            $user = new User(['name' => $validated['name'], 'email' => $validated['email'], 'password' => Str::random(64)]);
            $user->forceFill(['role' => $validated['role'], 'participant_type' => null])->save();
            $this->audit->record($request->user(), 'user.created', $user, ['role' => $user->role]);

            Password::sendResetLink(['email' => $user->email], function (User $user, string $token) {
                $user->notify(new AccountCreated($token));
            });

            return $user;
        });

        return redirect()->route('admin.accounts.index')
            ->with('success', "Akun {$user->name} dibuat. Tautan untuk membuat kata sandi dikirim ke {$user->email}.");
    }

    /**
     * Show the form that renames an organizer unit.
     */
    public function edit(User $account): View
    {
        Gate::authorize('update', $account);

        return view('admin.accounts.edit', ['account' => $account]);
    }

    /**
     * Save the new name of an organizer unit.
     */
    public function update(Request $request, User $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], [], ['name' => 'nama unit']);

        DB::transaction(function () use ($request, $account, $validated): void {
            $account->update(['name' => $validated['name']]);
            $this->audit->recordChanges($request->user(), 'user.renamed', $account);
        });

        return redirect()->route('admin.accounts.index')->with('success', 'Nama unit disimpan.');
    }

    /**
     * Send a new set-password link to an account that has no password yet.
     */
    public function sendSetupLink(Request $request, User $account): RedirectResponse
    {
        Gate::authorize('sendSetupLink', $account);

        $status = DB::transaction(function () use ($request, $account): string {
            $status = Password::sendResetLink(['email' => $account->email], function (User $user, string $token) {
                $user->notify(new AccountCreated($token));
            });

            if ($status === Password::RESET_LINK_SENT) {
                $this->audit->record($request->user(), 'user.setup_link_sent', $account);
            }

            return $status;
        });

        if ($status === Password::RESET_THROTTLED) {
            return back()->with('error', 'Tautan untuk akun ini baru saja dikirim. Coba lagi setelah 1 menit.');
        }

        return back()->with('success', "Tautan baru untuk membuat kata sandi dikirim ke {$account->email}.");
    }

    /**
     * Deactivate an account. Its data stays.
     */
    public function deactivate(Request $request, User $account): RedirectResponse
    {
        Gate::authorize('deactivate', $account);

        $this->accounts->deactivate($request->user(), $account);

        return back()->with('success', "Akun {$account->name} dinonaktifkan.");
    }

    /**
     * Activate a deactivated account again.
     */
    public function reactivate(Request $request, User $account): RedirectResponse
    {
        Gate::authorize('reactivate', $account);

        $this->accounts->reactivate($request->user(), $account);

        return back()->with('success', "Akun {$account->name} diaktifkan.");
    }
}
