<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = $request->user();

        if (!$user || !$user->hasRoleIn($roles)) {
            abort(403, 'Insufficient permissions.');
        }

        return $next($request);
    }
}
