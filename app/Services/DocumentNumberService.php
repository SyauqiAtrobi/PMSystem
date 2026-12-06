<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Nomor dokumen berurutan per prefix dan periode bulan Asia/Jakarta.
     */
    public function next(string $prefix, ?Carbon $date = null): string
    {
        $date = ($date ?? now())->copy()->timezone('Asia/Jakarta');
        $period = $date->format('ym');

        return DB::transaction(function () use ($prefix, $period): string {
            DocumentSequence::query()->insertOrIgnore([
                'prefix' => $prefix,
                'period' => $period,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('prefix', $prefix)
                ->where('period', $period)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_number = (int) $sequence->last_number + 1;
            $sequence->save();

            return sprintf('%s-%s-%04d', $prefix, $period, $sequence->last_number);
        }, 3);
    }
}
