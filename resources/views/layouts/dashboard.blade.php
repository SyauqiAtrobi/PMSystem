@php
    $user = auth()->user();
    $can = fn (\App\Enums\Permission $permission) => $user?->hasPermission($permission) ?? false;

    $groups = [
        'Utama' => [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'fa-chart-pie', 'show' => true],
            ['route' => 'projects.index', 'label' => 'Proyek', 'icon' => 'fa-folder-open', 'show' => $can(\App\Enums\Permission::ProjectsView)],
            ['route' => 'orders.index', 'label' => 'Pesanan', 'icon' => 'fa-receipt', 'show' => $can(\App\Enums\Permission::OrdersView)],
            ['route' => 'expenses.index', 'label' => 'Pengeluaran', 'icon' => 'fa-wallet', 'show' => $can(\App\Enums\Permission::ExpensesManage)],
            ['route' => 'shipments.index', 'label' => 'Kedatangan Barang', 'icon' => 'fa-truck-ramp-box', 'show' => $can(\App\Enums\Permission::ReceiptsRecord)],
            ['route' => 'returns.index', 'label' => 'Retur & Refund', 'icon' => 'fa-rotate-left', 'show' => $can(\App\Enums\Permission::ReturnsManage) || $can(\App\Enums\Permission::RefundsManage)],
            ['route' => 'inventory.index', 'label' => 'Stok', 'icon' => 'fa-boxes-stacked', 'show' => $can(\App\Enums\Permission::StockView)],
            ['route' => 'damage-reports.index', 'label' => 'Kerusakan', 'icon' => 'fa-triangle-exclamation', 'show' => $can(\App\Enums\Permission::DamagesReport) || $can(\App\Enums\Permission::LossesManage)],
            ['route' => 'financial-reports.index', 'label' => 'Keuangan', 'icon' => 'fa-chart-line', 'show' => $can(\App\Enums\Permission::FinanceView) && $can(\App\Enums\Permission::AmountsView)],
            ['route' => 'project-reports.index', 'label' => 'Profit Proyek', 'icon' => 'fa-chart-pie', 'show' => $can(\App\Enums\Permission::ReportsProfit) && $can(\App\Enums\Permission::AmountsView)],
            ['route' => 'daily-tasks.index', 'label' => 'Tugas Harian', 'icon' => 'fa-list-check', 'show' => $can(\App\Enums\Permission::TasksUpdateOwn) || $can(\App\Enums\Permission::TasksManage)],
        ],
        'Sistem' => [
            ['route' => 'users.index', 'label' => 'Pengguna & Hak Akses', 'icon' => 'fa-users-gear', 'show' => $can(\App\Enums\Permission::UsersManage) || $can(\App\Enums\Permission::RolesManage)],
            ['route' => 'settings.index', 'label' => 'Pengaturan', 'icon' => 'fa-sliders', 'show' => $can(\App\Enums\Permission::SettingsManage)],
        ],
    ];
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ rtrim(parse_url(url('/'), PHP_URL_PATH) ?? '', '/') }}">
    <title>@yield('title', $title ?? 'Dashboard') · {{ \App\Models\Setting::appName() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="@yield('page', $page ?? '')">
    <a href="#main-content" class="skip-link">Lewati ke konten</a>
    <div id="top-progress" class="top-progress" role="progressbar" aria-label="Memuat" aria-busy="true" hidden></div>

    <div class="app-shell">
        <div id="sidebar-backdrop" class="sidebar-backdrop" hidden></div>

        <aside id="sidebar" class="sidebar" data-open="false" aria-label="Navigasi utama">
            <div class="flex h-14 items-center gap-2 border-b border-line px-4">
                <span class="font-semibold" data-app-name>{{ \App\Models\Setting::appName() }}</span>
            </div>

            <nav class="flex-1 overflow-y-auto pb-4">
                @foreach ($groups as $group => $items)
                    @php $visible = array_filter($items, fn ($item) => $item['show']); @endphp
                    @if ($visible)
                        <p class="nav-group-title">{{ $group }}</p>
                        @foreach ($visible as $item)
                            <a href="{{ route($item['route']) }}" class="nav-link"
                                @if (request()->routeIs(\Illuminate\Support\Str::beforeLast($item['route'], '.').'.*') || request()->routeIs($item['route']))
                                    aria-current="page"
                                @endif>
                                <i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i>
                                {{ $item['label'] }}
                            </a>
                        @endforeach
                    @endif
                @endforeach
            </nav>
        </aside>

        <div class="main-area">
            <header class="topbar">
                <button type="button" class="btn btn-ghost btn-sm hidden" id="sidebar-toggle" tabindex="-1"
                    aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>

                <span class="topbar-brand lg:hidden">
                    <span class="topbar-brand-icon" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></span>
                    {{ \App\Models\Setting::appName() }}
                </span>

                <div class="min-w-0 flex-1">
                    @hasSection('breadcrumb')
                        <nav class="breadcrumb" aria-label="Breadcrumb">@yield('breadcrumb')</nav>
                    @elseif (isset($breadcrumb))
                        <nav class="breadcrumb" aria-label="Breadcrumb">{!! $breadcrumb !!}</nav>
                    @endif

                    {{-- Desktop: judul halaman berada di header. Halaman berbanner memakai judul banner. --}}
                    @unless (View::hasSection('banner'))
                        <div class="hidden min-w-0 items-baseline gap-3 lg:flex">
                            <h1 class="page-title truncate">@yield('heading', $heading ?? '')</h1>
                            @hasSection('subheading')
                                <p class="truncate text-muted">@yield('subheading')</p>
                            @elseif (isset($subheading))
                                <p class="truncate text-muted">{{ $subheading }}</p>
                            @endif
                        </div>
                    @endunless
                </div>

                <div class="relative">
                    <button type="button" class="btn btn-ghost btn-sm" id="user-menu-toggle"
                        aria-haspopup="true" aria-expanded="false" aria-controls="user-menu">
                        <i class="fa-solid fa-circle-user" aria-hidden="true"></i>
                        <span class="hidden sm:inline" data-user-name>{{ $user?->name }}</span>
                        <i class="fa-solid fa-chevron-down text-[10px]" aria-hidden="true"></i>
                    </button>
                    <div id="user-menu" class="absolute right-0 top-full z-30 mt-1 w-56 rounded-card border border-line bg-surface py-1 shadow-lg" hidden>
                        <div class="px-3 py-2">
                            <p class="font-medium" data-user-name>{{ $user?->name }}</p>
                            <p class="text-label text-muted">{{ $user?->roleLabel() }} · {{ $user?->username }}</p>
                        </div>
                        <hr class="border-line">
                        <a href="{{ route('profile.index') }}" class="block px-3 py-2 hover:bg-neutral-soft">Profil Saya</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-3 py-2 text-left hover:bg-neutral-soft">Keluar</button>
                        </form>
                    </div>
                </div>
            </header>

            @hasSection('banner')
                @yield('banner')
            @endif

            <main id="main-content" class="page-wrap page-wrap-app flex-1 space-y-4 @hasSection('banner') page-wrap-overlay @endif" tabindex="-1">
                <div class="@hasSection('banner') hidden @else flex @hasSection('actions') lg:justify-end @else lg:hidden @endif @endif flex-wrap items-start justify-between gap-3">
                    <div class="lg:hidden">
                        <h1 class="page-title">@yield('heading', $heading ?? '')</h1>
                        @hasSection('subheading')
                            <p class="mt-1 text-muted">@yield('subheading')</p>
                        @elseif (isset($subheading))
                            <p class="mt-1 text-muted">{{ $subheading }}</p>
                        @endif
                    </div>
                    @hasSection('actions')
                        <div class="flex flex-wrap items-center gap-2">@yield('actions')</div>
                    @endif
                </div>

                @hasSection('content')
                    @yield('content')
                @else
                    {{ $slot ?? '' }}
                @endif
            </main>
        </div>
    </div>

    @php
        $bottomPriority = ['dashboard', 'projects.index', 'orders.index', 'daily-tasks.index', 'shipments.index', 'expenses.index', 'inventory.index'];
        $allItems = collect($groups)->flatten(1)->where('show', true)->keyBy('route');
        $bottomItems = collect($bottomPriority)->filter(fn ($route) => $allItems->has($route))->take(4)->map(fn ($route) => $allItems[$route]);
    @endphp
    <nav class="bottom-bar" id="bottom-bar" aria-label="Navigasi cepat">
        @foreach ($bottomItems as $item)
            @php $active = request()->routeIs(\Illuminate\Support\Str::beforeLast($item['route'], '.').'.*') || request()->routeIs($item['route']); @endphp
            <a href="{{ route($item['route']) }}" class="bottom-link" @if ($active) aria-current="page" @endif>
                <span class="bottom-icon"><i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i></span>
                <span class="bottom-label">{{ \Illuminate\Support\Str::before($item['label'], ' &') }}</span>
            </a>
        @endforeach
        <button type="button" class="bottom-link" id="bottom-menu" aria-controls="sidebar" aria-expanded="false">
            <span class="bottom-icon"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i></span>
            <span class="bottom-label">Menu</span>
        </button>
    </nav>

    <x-toast />
    <x-confirm />
    @stack('modals')
    @stack('scripts')
</body>
</html>
