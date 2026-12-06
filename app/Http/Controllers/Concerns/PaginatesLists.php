<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\ListRequest;
use App\Support\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

trait PaginatesLists
{
    /**
     * Parameter daftar divalidasi `ListRequest`. Dipanggil setelah otorisasi agar pengguna tanpa izin tetap mendapat 403.
     */
    protected function perPage(): int
    {
        return app(ListRequest::class)->perPage();
    }

    /**
     * Urutan dari parameter `sort`, misalnya `code` atau `-code` (menurun). Kolom di luar daftar diabaikan.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $sortable
     * @param  string  $default  kolom urutan menurun setelah atau tanpa `sort`
     * @return Builder<TModel>
     */
    protected function sortList(Builder $query, array $sortable, string $default = 'id'): Builder
    {
        $sort = (string) app(ListRequest::class)->validated('sort');
        $column = ltrim($sort, '-');

        if (in_array($column, $sortable, true)) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        return $query->orderByDesc($default)->orderByDesc('id');
    }

    /**
     * @param  callable(mixed): array<string, mixed>  $transform
     * @param  array<string, mixed>  $extra  data tambahan di samping `items` dan `meta`
     */
    protected function listResponse(LengthAwarePaginator $paginator, callable $transform, array $extra = []): JsonResponse
    {
        $items = collect($paginator->items())->map($transform)->all();

        return ApiResponse::success('Daftar dimuat.', $extra + [
            'items' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }
}
