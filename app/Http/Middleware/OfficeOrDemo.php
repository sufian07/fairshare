<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The board shows what residents wrote, so only the demo is open to everyone. */
class OfficeOrDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config()->boolean('fairshare.demo') && $request->user() === null) {
            throw new AuthenticationException(redirectTo: route('login'));
        }

        return $next($request);
    }
}
