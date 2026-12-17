@php
    $appName = \App\Models\Setting::appName();
    $fmtQty = fn ($v) => \App\Support\Qty::format($v);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label Pengiriman · {{ $appName }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #f1f5f9; margin: 0; padding: 20px; font-size: 12px; line-height: 1.45; }
        .toolbar { max-width: 780px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-weight: 600; font-size: 13px; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        .labels-grid { max-width: 780px; margin: 0 auto; display: grid; grid-template-columns: 1fr; gap: 16px; }
        .label-card { background: #fff; border: 2px solid #0f172a; border-radius: 8px; padding: 16px 18px; break-inside: avoid; page-break-after: always; }
        .label-card:last-child { page-break-after: auto; }
        .label-top { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .sender { font-size: 16px; font-weight: 800; }
        .badge { display: inline-block; padding: 3px 8px; border: 1.5px solid #0f172a; border-radius: 4px; font-weight: 700; font-size: 11px; text-transform: uppercase; }
        .recipient { border: 1.5px solid #334155; border-radius: 6px; padding: 10px 12px; margin-bottom: 12px; }
        .recipient-tag { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #475569; margin-bottom: 4px; }
        .recipient-name { font-size: 16px; font-weight: 800; margin-bottom: 2px; }
        .recipient-pic { font-size: 13px; font-weight: 600; margin-bottom: 4px; }
        .recipient-addr { white-space: pre-line; font-size: 12.5px; }
        .meta-bar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; margin-bottom: 12px; font-size: 11.5px; }
        .items-list { margin: 0; padding-left: 18px; }
        .items-list li { margin-bottom: 3px; }
        .footer-note { margin-top: 10px; padding-top: 8px; border-top: 1px dashed #94a3b8; display: flex; justify-content: space-between; font-size: 11px; color: #475569; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .labels-grid { max-width: 100%; gap: 10px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ $orders->count() === 1 ? route('orders.show', $orders->first()) : route('orders.index') }}" class="btn">&larr; Kembali</a>
        <button type="button" class="btn btn-primary" id="btn-print-label">Cetak Label Pengiriman ({{ $orders->count() }})</button>
    </div>

    <main class="labels-grid">
        @forelse ($orders as $order)
            @php
                $latestDelivery = $order->deliveries->last();
                $courier = $latestDelivery?->courier_name ?: ($order->is_self_pickup ? 'AMBIL SENDIRI' : ($order->courier_option ?: 'KURIR'));
            @endphp
            <article class="label-card">
                <div class="label-top">
                    <div>
                        <div class="sender">{{ $appName }}</div>
                        <div style="font-size:11px;color:#475569;">PENGIRIM</div>
                    </div>
                    <div style="text-align:right;">
                        <span class="badge">{{ $courier }}</span>
                        <div style="font-weight:700;margin-top:4px;">{{ $order->code }}</div>
                    </div>
                </div>

                <div class="recipient">
                    <div class="recipient-tag">KEPADA / PENERIMA</div>
                    <div class="recipient-name">{{ $order->company_name }}</div>
                    <div class="recipient-pic">UP: {{ $order->pic_name }} · {{ $order->phone }}</div>
                    <div class="recipient-addr">{{ $order->shipping_address }}</div>
                </div>

                <div class="meta-bar">
                    <span><strong>Proyek:</strong> {{ $order->project->name }}</span>
                    <span><strong>Invoice:</strong> {{ $order->invoice_code }}</span>
                    @if ($latestDelivery?->tracking_number)
                        <span><strong>Resi:</strong> {{ $latestDelivery->tracking_number }}</span>
                    @endif
                    @if ($order->physical_invoice_required)
                        <span><strong>Invoice Fisik:</strong> Sertakan</span>
                    @endif
                </div>

                <div>
                    <strong style="display:block;font-size:11px;text-transform:uppercase;color:#475569;margin-bottom:4px;">Isi Paket ({{ $order->items->count() }} item):</strong>
                    <ul class="items-list">
                        @foreach ($order->items as $item)
                            <li><strong>{{ $fmtQty($item->qty) }} {{ $item->unit }}</strong> — {{ $item->name }}</li>
                        @endforeach
                    </ul>
                </div>

                @if ($order->notes)
                    <div style="margin-top:8px;font-size:11.5px;"><strong>Catatan:</strong> {{ $order->notes }}</div>
                @endif

                <div class="footer-note">
                    <span>Total Qty: {{ $fmtQty($order->items->sum('qty')) }}</span>
                    <span>Mohon ditangani dengan hati-hati · {{ now()->translatedFormat('d M Y') }}</span>
                </div>
            </article>
        @empty
            <p style="text-align:center;color:#64748b;">Tidak ada pesanan yang dipilih untuk dicetak.</p>
        @endforelse
    </main>

    <script>
        document.getElementById('btn-print-label')?.addEventListener('click', () => window.print());
    </script>
</body>
</html>
