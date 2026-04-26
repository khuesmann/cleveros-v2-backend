<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckCentralKey
{
    public function handle(Request $request, Closure $next): mixed
    {
        // Task 16 will implement central API key checking logic here.
        return $next($request);
    }
}
