<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PreventDuplicateSubmission;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            PreventDuplicateSubmission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error($exception->getMessage(), 422, $exception->errors());
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('Sesi Anda berakhir. Silakan masuk kembali.', 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('Anda tidak memiliki izin untuk tindakan ini.', 403);
        });

        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.', 419);
        });

        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return ApiResponse::error('Data tidak ditemukan.', 404);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $status = $exception->getStatusCode();

            if ($status < 400) {
                return null;
            }

            // Laravel mengubah beberapa exception menjadi HttpException sebelum handler khusus berjalan,
            // sehingga pesan bawaannya yang berbahasa Inggris dipetakan di sini.
            $message = match (true) {
                $status === 419 => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
                $status === 403 && in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) => 'Anda tidak memiliki izin untuk tindakan ini.',
                $status === 429 => 'Terlalu banyak percobaan. Coba lagi sebentar.',
                $exception->getMessage() !== '' => $exception->getMessage(),
                default => 'Permintaan tidak dapat diproses.',
            };

            return ApiResponse::error($message, $status);
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->expectsJson() || config('app.debug')) {
                return null;
            }

            return ApiResponse::error('Terjadi kesalahan pada server. Silakan coba lagi.', 500);
        });
    })->create();
