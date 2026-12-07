<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureMobileAccount
{
    public function handle(Request $request, Closure $next, ?string $role = null)
    {
        $user = $request->user();
        abort_unless($user && $user->tokenCan('mobile'), 401);
        abort_if($role !== 'logout' && ! $user->canAccessMobile(), 403);
        abort_if($role !== null && $role !== 'logout' && $user->rol !== $role, 403);

        return $next($request);
    }
}
