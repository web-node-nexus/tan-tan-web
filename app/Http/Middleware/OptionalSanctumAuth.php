<?php

namespace App\Http\Middleware;

use App\Support\ApiViewer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve Sanctum bearer tokens on public routes so policies/resources see the real user.
 */
final class OptionalSanctumAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = ApiViewer::user($request);
        if ($user) {
            Auth::setUser($user);
            $request->setUserResolver(static fn () => $user);
        }

        return $next($request);
    }
}
