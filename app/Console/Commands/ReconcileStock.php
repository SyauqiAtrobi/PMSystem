<?php

namespace App\Console\Commands;

use App\Services\FinanceReportService;
use App\Services\StockService;
use Illuminate\Console\Command;

class ReconcileStock extends Command
{
    protected $signature = 'stock:reconcile {--identity : Tampilkan identitas BR-30}';

    protected $description = 'Periksa qty stok terhadap buku mutasi dan alokasi';

    public function handle(StockService $stock, FinanceReportService $finance): int
    {
        $issues = $stock->reconcile();

        if ($issues === []) {
            $this->info('Stok konsisten: qty fisik dan alokasi sesuai buku mutasi.');
        } else {
            $this->error(count($issues).' selisih stok ditemukan:');

            foreach ($issues as $issue) {
                $this->line(sprintf(
                    'Lot #%d %s: %s diharapkan %d, tercatat %d',
                    $issue['lot_id'],
                    $issue['name'],
                    $issue['problem'],
                    $issue['expected'],
                    $issue['actual'],
                ));
            }
        }

        if ($this->option('identity')) {
            $identity = $finance->reconciliation();

            $this->newLine();
            $this->table(
                ['Komponen', 'Nilai'],
                [
                    ['Pembelian', number_format($identity['purchase_value'], 2, ',', '.')],
                    ['Belum datang', number_format($identity['undelivered'], 2, ',', '.')],
                    ['Persediaan', number_format($identity['inventory'], 2, ',', '.')],
                    ['HPP bersih', number_format($identity['hpp'], 2, ',', '.')],
                    ['Kerugian', number_format($identity['losses'], 2, ',', '.')],
                    ['Retur supplier diproses', number_format($identity['supplier_returns_open'], 2, ',', '.')],
                    ['Refund terealisasi', number_format($identity['supplier_refunds'], 2, ',', '.')],
                    ['Penyesuaian tambah (pengurang)', number_format($identity['adjustment_in'], 2, ',', '.')],
                    ['Selisih', number_format($identity['difference'], 2, ',', '.')],
                ],
            );

            if (! $identity['balanced']) {
                $this->error('Identitas BR-30 tidak seimbang.');

                return self::FAILURE;
            }
        }

        return $issues === [] ? self::SUCCESS : self::FAILURE;
    }
}
