<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Http\Controllers\Concerns\PaginatesLists;
use App\Models\Attachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Halaman review komponen. Route-nya hanya terdaftar pada environment local; seluruh datanya contoh.
 */
class UiKitController extends Controller
{
    use PaginatesLists;

    public function index(Request $request): View
    {
        $attachment = (new Attachment)->forceFill([
            'id' => 0,
            'category' => AttachmentCategory::Dokumentasi->value,
            'original_name' => 'contoh-dokumen-dengan-nama-yang-sangat-panjang-untuk-menguji-pemotongan-teks.pdf',
            'mime' => 'application/pdf',
        ])->setRelation('uploader', $request->user())->setRelation('attachable', null);

        return view('ui-kit', ['attachments' => collect([$attachment])]);
    }

    /**
     * Baris contoh untuk meninjau state tabel: kosong, satu halaman, banyak halaman, lambat, dan gagal.
     */
    public function data(Request $request): JsonResponse
    {
        $perPage = $this->perPage();
        $state = (string) $request->query('status', '250');

        abort_if($state === 'gagal', 500);

        if ($state === 'lambat') {
            sleep(3);
        }

        $search = Str::lower(trim((string) $request->query('search')));
        $total = in_array($state, ['0', '1', '25', '26'], true) ? (int) $state : 250;
        $rows = collect($total > 0 ? range(1, $total) : [])
            ->map(fn (int $number): array => [
                'number' => $number,
                'name' => 'Barang contoh '.$number,
                'amount' => $number * 1250000,
            ])
            ->when($search !== '', fn ($items) => $items->filter(fn (array $row) => str_contains(Str::lower($row['name']), $search)))
            ->sortBy('number', SORT_NUMERIC, $request->query('sort') === '-number')
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return $this->listResponse(
            new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page),
            fn (array $row): array => $row,
        );
    }
}
