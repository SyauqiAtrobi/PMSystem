@php
    $appName = \App\Models\Setting::appName();
    $fmtQty = fn ($v) => \App\Support\Qty::format($v);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPK {{ $order->code }} · {{ $appName }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #f1f5f9; margin: 0; padding: 24px; font-size: 13px; line-height: 1.5; }
        .toolbar { max-width: 820px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-weight: 600; font-size: 13px; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 28px 32px; box-shadow: 0 2px 12px rgba(15,23,42,.08); }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
        .brand { font-size: 20px; font-weight: 800; letter-spacing: -0.02em; }
        .doc-title { text-align: right; }
        .doc-title h1 { margin: 0; font-size: 18px; letter-spacing: 0.04em; text-transform: uppercase; }
        .doc-code { font-size: 14px; font-weight: 700; color: #1d4ed8; margin-top: 2px; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 18px; }
        .meta-box { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; }
        .meta-box h2 { margin: 0 0 6px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; }
        .meta-row { display: flex; gap: 8px; margin-bottom: 3px; }
        .meta-label { width: 105px; color: #64748b; flex-shrink: 0; }
        .meta-val { font-weight: 600; word-break: break-word; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #334155; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .check-box { display: inline-block; width: 16px; height: 16px; border: 1.5px solid #475569; border-radius: 3px; }
        .notes-box { border: 1px dashed #94a3b8; border-radius: 8px; padding: 10px 14px; margin-bottom: 18px; background: #f8fafc; }
        .spk-images { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; }
        .spk-img-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px; text-align: center; break-inside: avoid; }
        .spk-img-card img { max-width: 100%; max-height: 280px; object-fit: contain; border-radius: 4px; }
        .spk-img-name { font-size: 11px; color: #64748b; margin-top: 4px; word-break: break-all; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 28px; break-inside: avoid; }
        .sig-box { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; text-align: center; }
        .sig-space { height: 56px; }
        .sig-label { font-size: 12px; font-weight: 600; border-top: 1px solid #cbd5e1; padding-top: 6px; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('orders.show', $order) }}" class="btn">&larr; Kembali ke Pesanan</a>
        <button type="button" class="btn btn-primary" id="btn-print-doc">Cetak SPK</button>
    </div>

    <main class="sheet">
        <header class="header">
            <div>
                <div class="brand">{{ $appName }}</div>
                <div style="color:#64748b;font-size:12px;">Dokumen Produksi Internal (Tanpa Nominal Harga)</div>
            </div>
            <div class="doc-title">
                <h1>Surat Perintah Kerja (SPK)</h1>
                <div class="doc-code">{{ $order->code }} · {{ $order->invoice_code }}</div>
                <div style="font-size:12px;color:#475569;">Dicetak: {{ now()->translatedFormat('d M Y H:i') }}</div>
            </div>
        </header>

        <section class="meta-grid">
            <div class="meta-box">
                <h2>Informasi Proyek &amp; Jadwal</h2>
                <div class="meta-row"><span class="meta-label">Proyek</span><span class="meta-val">{{ $order->project->code }} · {{ $order->project->name }}</span></div>
                <div class="meta-row"><span class="meta-label">Deadline</span><span class="meta-val">{{ $order->project->target_date ? $order->project->target_date->translatedFormat('d M Y') : '-' }}</span></div>
                <div class="meta-row"><span class="meta-label">Status</span><span class="meta-val">{{ $order->status->label() }}</span></div>
                <div class="meta-row"><span class="meta-label">Pengiriman</span><span class="meta-val">{{ $order->is_self_pickup ? 'Ambil Sendiri' : ($order->courier_option ?: 'Kirim ke Alamat') }}</span></div>
            </div>
            <div class="meta-box">
                <h2>Informasi Pelanggan</h2>
                <div class="meta-row"><span class="meta-label">Perusahaan</span><span class="meta-val">{{ $order->company_name }}</span></div>
                <div class="meta-row"><span class="meta-label">PIC</span><span class="meta-val">{{ $order->pic_name }}</span></div>
                <div class="meta-row"><span class="meta-label">Telepon</span><span class="meta-val">{{ $order->phone }}</span></div>
                <div class="meta-row"><span class="meta-label">Alamat Kirim</span><span class="meta-val">{{ $order->shipping_address }}</span></div>
            </div>
        </section>

        <table>
            <thead>
                <tr>
                    <th class="center" style="width:40px;">No</th>
                    <th>Nama Item &amp; Spesifikasi</th>
                    <th class="num" style="width:110px;">Qty</th>
                    <th class="center" style="width:70px;">QC</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $index => $item)
                    <tr>
                        <td class="center">{{ $index + 1 }}</td>
                        <td>
                            <strong>{{ $item->name }}</strong>
                            @if ($item->notes)
                                <div style="color:#475569;margin-top:3px;white-space:pre-line;">{{ $item->notes }}</div>
                            @endif
                        </td>
                        <td class="num"><strong>{{ $fmtQty($item->qty) }} {{ $item->unit }}</strong></td>
                        <td class="center"><span class="check-box"></span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($order->notes)
            <div class="notes-box">
                <strong style="display:block;margin-bottom:4px;">Catatan Pesanan:</strong>
                <div style="white-space:pre-line;">{{ $order->notes }}</div>
            </div>
        @endif

        @php
            $imageSpks = $spkAttachments->filter(fn ($att) => str_starts_with((string) $att->mime, 'image/'));
        @endphp
        @if ($imageSpks->isNotEmpty())
            <h2 style="font-size:13px;text-transform:uppercase;letter-spacing:.04em;margin:0 0 10px;color:#334155;">Lampiran Desain / SPK ({{ $imageSpks->count() }})</h2>
            <div class="spk-images">
                @foreach ($imageSpks as $att)
                    <div class="spk-img-card">
                        <img src="{{ route('attachments.show', $att) }}" alt="{{ $att->original_name }}">
                        <div class="spk-img-name">{{ $att->original_name }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <section class="signatures">
            <div class="sig-box">
                <div style="font-size:11px;color:#64748b;">Disiapkan oleh</div>
                <div class="sig-space"></div>
                <div class="sig-label">Admin / PIC</div>
            </div>
            <div class="sig-box">
                <div style="font-size:11px;color:#64748b;">Dikerjakan oleh</div>
                <div class="sig-space"></div>
                <div class="sig-label">Tim Produksi</div>
            </div>
            <div class="sig-box">
                <div style="font-size:11px;color:#64748b;">Diperiksa oleh</div>
                <div class="sig-space"></div>
                <div class="sig-label">QC &amp; Packing</div>
            </div>
        </section>
    </main>

    <script>
        document.getElementById('btn-print-doc')?.addEventListener('click', () => window.print());
    </script>
</body>
</html>
