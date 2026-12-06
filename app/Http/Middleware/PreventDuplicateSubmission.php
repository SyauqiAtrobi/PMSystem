<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PreventDuplicateSubmission
{
    public const HEADER = 'X-Submission-Token';

    /**
     * Rute tulis tanpa token: keduanya tidak membuat catatan, boleh dikirim sebagai form HTML biasa,
     * dan mengganti sesi. Login sudah dibatasi rate limit.
     *
     * @var array<int, string>
     */
    public const EXCEPT_ROUTES = ['login.attempt', 'logout'];

    private const TTL_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->routeIs(...self::EXCEPT_ROUTES)) {
            return $next($request);
        }

        $token = $request->header(self::HEADER);

        if (! Str::isUuid($token)) {
            $message = 'Token pengiriman tidak ada atau tidak valid. Muat ulang halaman lalu coba lagi.';

            return ApiResponse::error($message, 422, ['submission_token' => [$message]]);
        }

        $key = 'submission:'.($request->user()?->id ?? $request->ip()).':'.Str::lower($token);

        if (! Cache::add($key, '1', self::TTL_SECONDS)) {
            return ApiResponse::error('Permintaan ini sudah diproses. Muat ulang halaman bila perlu.', 409);
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            Cache::forget($key);

            throw $exception;
        }

        if (! $response->isSuccessful()) {
            Cache::forget($key);
        }

        return $response;
    }
}
