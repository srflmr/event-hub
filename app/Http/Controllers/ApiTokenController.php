<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    /**
     * The most active tokens one account may have.
     */
    private const int MAX_ACTIVE = 5;

    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the active tokens of the user and the form for a new one.
     */
    public function index(Request $request): View
    {
        $newToken = session('new_token');

        return view('api-tokens.index', [
            'tokens' => $request->user()->activeTokens()->latest()->orderByDesc('id')->get(),
            'scopes' => $request->user()->tokenScopes(),
            'lifetimes' => $request->user()->tokenLifetimes(),
            'newToken' => $newToken === null ? null : Crypt::decryptString($newToken),
        ]);
    }

    /**
     * Create a token and show it once.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'scope' => ['required', Rule::in(array_keys($user->tokenScopes()))],
            'lifetime' => ['required', Rule::in(array_keys($user->tokenLifetimes()))],
            'password' => ['required', 'current_password'],
        ], [], [
            'name' => 'nama token',
            'scope' => 'cakupan',
            'lifetime' => 'masa berlaku',
        ]);

        $token = DB::transaction(function () use ($user, $validated): ?string {
            // Two requests at the same moment must not both create the last token.
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($user->activeTokens()->count() >= self::MAX_ACTIVE) {
                return null;
            }

            $token = $user->createToken($validated['name'], [$validated['scope']], now()->addDays((int) $validated['lifetime']));

            if ($user->role !== 'participant') {
                $this->audit->record($user, 'user.token_created', $user, [
                    'token_id' => $token->accessToken->id,
                    'name' => $validated['name'],
                    'scope' => $validated['scope'],
                ]);
            }

            return $token->plainTextToken;
        });

        if ($token === null) {
            return redirect()
                ->route('api-tokens.index')
                ->withInput($request->except('password'))
                ->with('error', 'Sudah ada '.self::MAX_ACTIVE.' token aktif. Cabut salah satu untuk membuat token baru.');
        }

        // Encrypted, because sessions are stored in the database and the token itself is stored only as a hash.
        return redirect()->route('api-tokens.index')->with('new_token', Crypt::encryptString($token));
    }

    /**
     * Revoke a token of the user.
     */
    public function destroy(Request $request, int $token): RedirectResponse
    {
        $user = $request->user();
        // Only the tokens of the user, so an id of someone else is not found.
        $token = $user->tokens()->findOrFail($token);

        DB::transaction(function () use ($user, $token): void {
            $token->delete();

            if ($user->role !== 'participant') {
                $this->audit->record($user, 'user.token_revoked', $user, ['token_id' => $token->id, 'name' => $token->name]);
            }
        });

        return redirect()->route('api-tokens.index')->with('success', "Token {$token->name} dicabut.");
    }
}
