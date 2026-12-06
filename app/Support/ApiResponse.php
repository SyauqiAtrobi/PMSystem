<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function success(string $message = 'Berhasil.', array $data = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data === [] ? new \stdClass : $data,
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $data
     */
    public static function error(string $message, int $status = 422, array $errors = [], array $data = []): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'data' => $data === [] ? new \stdClass : $data,
            'errors' => $errors === [] ? new \stdClass : $errors,
        ], $status);
    }
}
