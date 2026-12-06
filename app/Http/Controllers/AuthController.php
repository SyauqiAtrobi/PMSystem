<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(LoginRequest $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validated();

        $login = mb_strtolower(trim($credentials['login']));
        $account = User::query()->where(str_contains($login, '@') ? 'email' : 'username', $login)->value('id') ?? $login;
        $key = 'login:'.sha1($account.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $message = "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.";

            if ($request->expectsJson()) {
                return ApiResponse::error($message, 429, ['login' => $message]);
            }

            throw ValidationException::withMessages(['login' => $message]);
        }

        if (! $this->attempt($login, $credentials['password'], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            $message = 'Username/email atau password salah.';

            if ($request->expectsJson()) {
                return ApiResponse::error($message, 422, ['login' => $message]);
            }

            throw ValidationException::withMessages(['login' => $message]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        if ($request->expectsJson()) {
            return ApiResponse::success('Berhasil masuk.', ['redirect' => route('dashboard')]);
        }

        return redirect()->intended(route('dashboard'));
    }

    private function attempt(string $login, string $password, bool $remember): bool
    {
        $field = str_contains($login, '@') ? 'email' : 'username';

        $user = User::query()->where($field, $login)->first();

        if ($user === null) {
            return false;
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => 'Akun Anda nonaktif. Hubungi Super Admin.',
            ]);
        }

        if (! Auth::attempt([$field => $login, 'password' => $password], $remember)) {
            return false;
        }

        return true;
    }

    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return ApiResponse::success('Berhasil keluar.', ['redirect' => route('login')]);
        }

        return redirect()->route('login');
    }
}
