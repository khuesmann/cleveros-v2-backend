<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckCentralKey
{
    public function handle(Request $request, Closure $next): mixed
    {
        $key = config('app.central_api_key');

        if (!$key || $request->header('X-Central-Key') !== $key) {
            abort(401, 'Invalid central API key.');
        }

        return $next($request);
    }
}
