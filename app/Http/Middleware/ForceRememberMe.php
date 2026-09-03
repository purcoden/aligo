<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceRememberMe
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Jika sedang post ke login, tambahkan parameter remember
        if ($request->is('login') && $request->isMethod('POST')) {
            $request->merge(['remember' => true]);
        }

        return $next($request);
    }
}
