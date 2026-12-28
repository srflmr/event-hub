<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides events that no admin approved, also from their managers.
 */
class EnsureEventIsPublished
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->route('event')?->approved_at === null, 404);

        return $next($request);
    }
}
