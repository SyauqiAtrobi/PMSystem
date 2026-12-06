<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akun Anda nonaktif. Hubungi Super Admin.',
                    'data' => new \stdClass,
                    'errors' => new \stdClass,
                ], 401);
            }

            return redirect()->route('login')->withErrors([
                'login' => 'Akun Anda nonaktif. Hubungi Super Admin.',
            ]);
        }

        return $next($request);
    }
}
