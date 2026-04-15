<?php

namespace Classiebit\Eventmie\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class ThrottleRecaptcha
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $key = 'recaptcha:'.$request->ip();

        // Limit to 5 attempts per 15 minutes per IP
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            Log::warning('ThrottleRecaptcha: Too many attempts', [
                'ip' => $request->ip(),
                'seconds_remaining' => $seconds,
            ]);

            return redirect()->back()
                ->withInput($request->except('password'))
                ->withErrors([
                    'g-recaptcha-response' => 'Too many attempts. Please try again in '.ceil($seconds / 60).' minute(s).',
                ]);
        }

        RateLimiter::hit($key, 900); // 15 minutes = 900 seconds

        return $next($request);
    }
}

