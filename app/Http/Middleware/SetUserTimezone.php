<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetUserTimezone
{
    public function handle(Request $request, Closure $next)
    {
        $tz = Auth::user()->google_timezone ?? config('app.timezone', 'UTC');
        if ($tz && is_string($tz)) {
            config(['app.timezone' => $tz]);
            @date_default_timezone_set($tz);
        }

        return $next($request);
    }
}

