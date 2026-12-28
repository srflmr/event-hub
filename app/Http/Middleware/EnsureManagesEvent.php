<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides events of other organizers, and refuses an action that the event does not allow now.
 */
class EnsureManagesEvent
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  string|null  $ability  the method of EventPolicy for the action
     */
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $event = $request->route('event');
        abort_unless($request->user()->can('view', $event), 404);

        return $ability === null || $request->user()->can($ability, $event) ? $next($request) : ApiError::notPossibleNow();
    }
}
