@extends('layouts.dashboard')

@section('title', 'Dashboard')
@php
    $page = 'dashboard';
    $heading = 'Dashboard';
    $subheading = 'Ringkasan pekerjaan hari ini.';
    $rupiah = fn ($value) => ((float) $value < 0 ? '-' : '').'Rp'.number_format(abs((float) $value), 0, ',', '.');
    $date = fn (string $value, string $format) => \Illuminate\Support\Carbon::parse($value)->translatedFormat($format);
    $links = [
        'projects_running' => ['Proyek berjalan', route('projects.index', ['status' => 'berjalan'])],
        'orders_active' => ['Pesanan belum selesai', route('orders.index', ['status' => 'berjalan'])],
        'tasks_open' => ['Tugas saya yang terbuka', route('daily-tasks.index', ['status' => 'terbuka'])],
        'undelivered' => ['Barang belum lengkap datang', route('shipments.index', ['pending' => 1])],
    ];

    $icons = ['projects_running' => 'fa-folder-open', 'orders_active' => 'fa-receipt', 'tasks_open' => 'fa-list-check', 'undelivered' => 'fa-truck-ramp-box'];
    $tones = ['projects_running' => 'brand', 'orders_active' => 'teal', 'tasks_open' => 'amber', 'undelivered' => 'violet'];
    $shortLinks = ['projects_running' => 'Proyek', 'orders_active' => 'Pesanan', 'tasks_open' => 'Tugas saya', 'undelivered' => 'Kedatangan barang'];
    $hour = now()->hour;
    $greeting = match (true) { $hour < 11 => 'Selamat pagi', $hour < 15 => 'Selamat siang', $hour < 18 => 'Selamat sore', default => 'Selamat malam' };
    $trendOf = function (array $rows, string $key, bool $invert = false): ?array {
        if (count($rows) < 2) {
            return null;
        }
        $now = (float) $rows[array_key_last($rows)][$key];
        $before = (float) $rows[array_key_last($rows) - 1][$key];
        if ($before == 0.0) {
            return $now == 0.0 ? ['dir' => 'flat', 'text' => 'Sama dengan bulan lalu', 'invert' => $invert] : ['dir' => $now > 0 ? 'up' : 'down', 'text' => 'Bulan lalu nol', 'invert' => $invert];
        }
        $pct = (int) round((($now - $before) / abs($before)) * 100);

        return ['dir' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'), 'text' => ($pct > 0 ? '+' : '').$pct.'% dari bulan lalu', 'invert' => $invert];
    };
    $palette = ['order_baru' => '#64748b', 'design_approve' => '#0b5c8a', 'siap_produksi' => '#d97706', 'siap_kirim' => '#7c3aed', 'selesai' => '#157347', 'retur' => '#b42318'];

    if ($money !== null) {
        $period = ['from' => $money['from'], 'to' => $money['to']];
        // Warna sudah diperiksa untuk buta warna; urutannya tetap per seri.
        $series = array_filter([
            'sales' => ['label' => 'Penjualan', 'color' => '#1d4ed8', 'url' => route('project-reports.index', $period)],
            'income' => ['label' => 'Kas masuk', 'color' => '#0d9488', 'url' => route('financial-reports.index', ['type' => 'masuk'] + $period)],
            'expense' => ['label' => 'Kas keluar', 'color' => '#d97706', 'url' => route('financial-reports.index', ['type' => 'keluar'] + $period)],
        ], fn (string $key) => array_key_exists($key.'_month', $money), ARRAY_FILTER_USE_KEY);
        $chartSeries = collect($series)->map(fn (array $item, string $key) => [
            'label' => $item['label'], 'color' => $item['color'], 'data' => array_column($money['series'], $key),
        ])->values();
    }
@endphp

@section('banner')
    <section class="banner" aria-label="Sapaan">
        <div class="banner-image" aria-hidden="true"></div>
        <div class="banner-inner">
            <p class="banner-date">{{ now()->translatedFormat('l, d F Y') }}</p>
            <h1 class="banner-title">{{ $greeting }}, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</h1>
            <p class="banner-text">
                @if (isset($cards['tasks_open']))
                    @if ($cards['tasks_open'] > 0)
                        Anda punya <strong>{{ $cards['tasks_open'] }} tugas</strong> yang masih terbuka.
                    @else
                        Semua tugas Anda sudah selesai. Kerja bagus.
                    @endif
                @else
                    Ringkasan pekerjaan yang dapat Anda akses.
                @endif
            </p>
        </div>
    </section>
@endsection

@section('content')
    @if ($cards !== [])
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($cards as $key => $value)
                <x-stat-card :label="$links[$key][0]" :value="number_format($value, 0, ',', '.')" :count="$value" :href="$links[$key][1]"
                    :icon="$icons[$key]" :tone="$tones[$key]" />
            @endforeach
        </div>
    @endif

    @if ($canSeeBoard ?? false)
        <section id="dashboard-board" class="card" data-board-url="{{ route('dashboard.board') }}" aria-label="Jadwal dan Kanban Produksi">
            <div class="card-header flex-wrap gap-2">
                <span class="font-semibold"><i class="fa-solid fa-table-columns text-brand" aria-hidden="true"></i> Papan Produksi &amp; Jadwal</span>
                <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Model tampilan dashboard">
                    <button type="button" class="btn btn-sm btn-primary" role="tab" aria-selected="true" data-board-tab="calendar">
                        <i class="fa-regular fa-calendar-days" aria-hidden="true"></i> Kalender
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary" role="tab" aria-selected="false" data-board-tab="kanban-project">
                        <i class="fa-solid fa-folder-tree" aria-hidden="true"></i> Kanban per Proyek
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary" role="tab" aria-selected="false" data-board-tab="kanban-status">
                        <i class="fa-solid fa-bars-progress" aria-hidden="true"></i> Kanban per Status
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div data-board-panel="calendar" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <button type="button" class="btn btn-secondary btn-sm" data-cal-nav="prev" aria-label="Bulan sebelumnya"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-secondary btn-sm" data-cal-nav="next" aria-label="Bulan berikutnya"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
                            <button type="button" class="btn btn-ghost btn-sm" data-cal-nav="today">Hari ini</button>
                        </div>
                        <h3 class="text-base font-bold" data-cal-title>Memuat kalender…</h3>
                        <div class="flex flex-wrap items-center gap-2 text-label text-muted">
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#475569]"></span> Order Baru</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#0284c7]"></span> Design</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#d97706]"></span> Produksi</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#7c3aed]"></span> Siap Kirim</span>
                            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-[#16a34a]"></span> Selesai</span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <div class="min-w-[640px]" data-cal-grid></div>
                    </div>
                </div>

                <div data-board-panel="kanban-project" hidden>
                    <p class="mb-3 text-label text-muted">Diurutkan berdasarkan deadline proyek terdekat, menampilkan deadline dan total qty.</p>
                    <div class="board-scroll" data-kanban-project></div>
                </div>

                <div data-board-panel="kanban-status" hidden>
                    <p class="mb-3 text-label text-muted">Pesanan dikelompokkan berdasarkan tahap status produksi.</p>
                    <div class="board-scroll" data-kanban-status></div>
                </div>
            </div>
        </section>
    @endif

    @if ($money !== null)
        <div class="grid grid-cols-2 gap-3 {{ isset($series['income'], $series['expense']) ? 'lg:grid-cols-4' : (count($series) === 1 ? 'lg:grid-cols-1' : 'lg:grid-cols-2') }}">
            @php $moneyIcons = ['sales' => 'fa-sack-dollar', 'income' => 'fa-arrow-down-long', 'expense' => 'fa-arrow-up-long']; $moneyTones = ['sales' => 'brand', 'income' => 'teal', 'expense' => 'amber']; @endphp
            @foreach ($series as $key => $item)
                <x-stat-card :label="$item['label'].' bulan ini'" :value="$rupiah($money[$key.'_month'])" :count="$money[$key.'_month']" format="rupiah"
                    :href="$item['url']" :icon="$moneyIcons[$key]" :tone="$moneyTones[$key]" :trend="$trendOf($money['series'], $key, $key === 'expense')" />
            @endforeach
            @if (isset($series['income'], $series['expense']))
                @php $net = $money['income_month'] - $money['expense_month']; @endphp
                <x-stat-card label="Selisih kas bulan ini" :value="$rupiah($net)" :count="$net" format="rupiah"
                    icon="fa-scale-balanced" :tone="$net >= 0 ? 'teal' : 'red'" note="Kas masuk dikurangi kas keluar" />
            @endif
        </div>

        <section class="card" aria-labelledby="chart-title">
            <h2 id="chart-title" class="card-header">{{ ucfirst(strtolower(collect($series)->pluck('label')->join(', ', ' dan '))) }} per bulan</h2>
            <div class="card-body space-y-3">
                @if ($chartSeries->pluck('data')->flatten()->filter()->isEmpty())
                    <p class="text-muted">Belum ada transaksi dalam enam bulan terakhir.</p>
                @else
                    <div class="relative h-64">
                        <canvas data-chart data-chart-type="bar" role="img" aria-label="Grafik enam bulan terakhir; angkanya ada pada tabel di bawah."
                            data-chart-labels="{{ json_encode(array_column($money['series'], 'month')) }}"
                            data-chart-series="{{ $chartSeries->toJson() }}"></canvas>
                    </div>
                    @isset($series['sales'])
                        <p class="text-label text-muted">Penjualan dihitung saat pesanan Selesai, dikurangi kredit retur. Angkanya dapat berbeda dari kas masuk.</p>
                    @endisset
                    <details>
                        <summary class="link-action cursor-pointer">Lihat sebagai tabel</summary>
                        <div class="mt-2 overflow-x-auto">
                            <table class="table-data table-cards">
                                <thead>
                                    <tr><th scope="col">Bulan</th>@foreach ($series as $item)<th scope="col" class="num">{{ $item['label'] }}</th>@endforeach</tr>
                                </thead>
                                <tbody>
                                    @foreach ($money['series'] as $row)
                                        <tr>
                                            <td data-label="Bulan">{{ $row['month'] }}</td>
                                            @foreach ($series as $key => $item)
                                                <td data-label="{{ $item['label'] }}" class="num">{{ $rupiah($row[$key]) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </div>
        </section>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        @if ($tasks !== null)
            <section class="card lg:col-span-2" aria-labelledby="tasks-title">
                <h2 id="tasks-title" class="card-header">Tugas saya</h2>
                <div class="card-body card-scroll" tabindex="0" role="region" aria-labelledby="tasks-title">
                    @forelse ($tasks as $task)
                        <a href="{{ route('daily-tasks.index', ['task' => $task['id']]) }}"
                            class="task-row">
                            <span class="min-w-0">
                                <span class="block font-medium break-words">{{ $task['title'] }}</span>
                                <span class="text-label text-muted">{{ $task['project'] ?? 'Tanpa proyek' }}{{ $task['deadline'] ? ' · Deadline '.$date($task['deadline'], 'd M Y H:i') : '' }}</span>
                            </span>
                            <span class="flex flex-wrap items-center gap-2">
                                @if ($task['overdue'])
                                    <span class="badge badge-danger">Lewat deadline</span>
                                @endif
                                <span class="badge badge-{{ $task['status_badge'] }}">{{ $task['status_label'] }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="text-muted">Tidak ada tugas terbuka.</p>
                    @endforelse
                </div>
            </section>
        @endif

        @if ($order_status !== null)
            <section class="card" aria-labelledby="status-title">
                <h2 id="status-title" class="card-header">Status pesanan</h2>
                <div class="card-body">
                    @if ($order_status === [])
                        <p class="text-muted">Belum ada pesanan.</p>
                    @else
                        @php
                            $total = max(1, array_sum($order_status));
                            $offset = 0;
                            $done = (int) round((($order_status['selesai'] ?? 0) / $total) * 100);
                        @endphp
                        <div class="donut-wrap">
                            <svg class="donut" viewBox="0 0 42 42" role="img" aria-label="Komposisi status pesanan">
                                <circle cx="21" cy="21" r="15.915" fill="none" stroke="var(--color-neutral-soft)" stroke-width="5" />
                                @foreach (\App\Enums\OrderStatus::cases() as $i => $status)
                                    @php $share = (($order_status[$status->value] ?? 0) / $total) * 100; @endphp
                                    @if ($share > 0)
                                        <circle class="donut-seg" cx="21" cy="21" r="15.915" fill="none" stroke="{{ $palette[$status->value] }}" stroke-width="5"
                                            pathLength="100" stroke-dasharray="{{ round($share, 2) }} {{ round(100 - $share, 2) }}" stroke-dashoffset="{{ -round($offset, 2) }}"
                                            style="--i: {{ $i }}" />
                                    @endif
                                    @php $offset += $share; @endphp
                                @endforeach
                            </svg>
                            <div class="donut-center">
                                <span class="donut-total" data-count="{{ array_sum($order_status) }}" data-count-format="int">{{ array_sum($order_status) }}</span>
                                <span class="text-label text-muted">pesanan</span>
                            </div>
                        </div>
                        <p class="mt-3 text-center text-label text-muted"><strong class="text-ink">{{ $done }}%</strong> sudah selesai</p>
                        <div class="mt-3 space-y-1">
                            @foreach (\App\Enums\OrderStatus::cases() as $i => $status)
                                @php $n = $order_status[$status->value] ?? 0; @endphp
                                <a href="{{ route('orders.index', ['status' => $status->value]) }}" class="status-row">
                                    <span class="flex items-center gap-2"><span class="status-dot" style="background: {{ $palette[$status->value] }}"></span>{{ $status->label() }}</span>
                                    <span class="font-medium tabular-nums">{{ $n }}</span>
                                    <span class="status-bar" aria-hidden="true"><span style="--w: {{ round(($n / $total) * 100) }}%; --i: {{ $i }}; background: {{ $palette[$status->value] }}"></span></span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        @endif
    </div>

    <section class="card" aria-labelledby="activity-title">
        <h2 id="activity-title" class="card-header">Aktivitas terbaru</h2>
        <div class="card-body card-scroll" tabindex="0" role="region" aria-labelledby="activity-title">
            @forelse ($activity as $log)
                <div class="timeline-item">
                    <span class="timeline-dot" aria-hidden="true"></span>
                    <span class="min-w-0 flex-1 break-words">{{ $log['label'] }} · {{ $log['user'] ?? 'Sistem' }}
                        @if ($log['project'])
                            <span class="block text-label text-muted">{{ $log['project'] }}</span>
                        @endif
                    </span>
                    <time class="text-label text-muted">{{ $date($log['created_at'], 'd M Y H:i') }}</time>
                </div>
            @empty
                <p class="text-muted">Belum ada aktivitas.</p>
            @endforelse
        </div>
    </section>
@endsection
