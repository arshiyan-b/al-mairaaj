<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Switching a teacher off also ends sessions they already have open. */
class LogOutInactiveTeachers
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->role?->slug !== 'teacher' || ! $user->teacher || $user->teacher->isActive()) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => 'Your account is inactive. Please contact the academy.'], 401)
            : redirect()->route('login', ['inactive' => 1]);
    }
}
