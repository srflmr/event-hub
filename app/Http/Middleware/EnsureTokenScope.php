<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only tokens made for this part of the API. The policies still check the account itself.
 */
class EnsureTokenScope
{
    /**
     * Compares the scope itself, because Sanctum lets a token with the ability "*" do everything.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        if (! in_array($scope, $request->user()->currentAccessToken()->abilities, true)) {
            return ApiError::response(403, 'wrong_scope', 'Cakupan token ini tidak sesuai.');
        }

        return $next($request);
    }
}
