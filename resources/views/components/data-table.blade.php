@props([
    'id',
    'url',
    'columns' => [],
    'searchable' => true,
    'searchPlaceholder' => 'Cari…',
    'empty' => 'Belum ada data.',
    'selectable' => false,
])

<section id="{{ $id }}" class="space-y-3" data-datatable data-url="{{ $url }}" data-empty="{{ $empty }}" @if ($selectable) data-selectable="true" @endif>
    <div class="dt-toolbar flex flex-wrap items-end justify-between gap-2">
        <div class="flex flex-1 flex-nowrap items-end gap-2 md:flex-wrap">
            @if ($searchable)
                <div class="min-w-0 flex-1 md:min-w-[12rem] md:max-w-xs">
                    <label for="{{ $id }}-search" class="label max-md:sr-only">Cari</label>
                    <div class="input-icon">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input id="{{ $id }}-search" type="search" class="input" data-datatable-search
                            placeholder="{{ $searchPlaceholder }}" autocomplete="off">
                    </div>
                </div>
            @endif
            @isset($filters)
                <button type="button" class="btn btn-secondary dt-filter-toggle md:hidden" data-filter-toggle
                    aria-haspopup="dialog" aria-expanded="false" aria-label="Filter">
                    <i class="fa-solid fa-filter" aria-hidden="true"></i>
                    <span class="dt-filter-badge" data-filter-badge hidden></span>
                </button>
                <div class="dt-filter-panel" data-filter-panel data-open="false">
                    <div class="dt-sheet-backdrop" data-filter-cancel></div>
                    <div class="dt-sheet" role="dialog" aria-modal="true" aria-label="Filter">
                        <header class="dt-sheet-head">
                            <h3 class="text-base font-semibold">Filter</h3>
                            <button type="button" class="dt-reset" data-filter-reset>Reset</button>
                        </header>
                        <div class="dt-filters" data-filter-fields>{{ $filters }}</div>
                        <div class="dt-sheet-foot">
                            <button type="button" class="btn btn-primary w-full" data-filter-apply>Terapkan</button>
                        </div>
                    </div>
                </div>
            @endisset
        </div>
        @isset($actions)
            <div class="flex items-end gap-2" data-dt-actions>{{ $actions }}</div>
        @endisset

        @isset($chips)
            <div class="dt-chips basis-full">{{ $chips }}</div>
        @endisset
    </div>

    @if ($selectable && isset($bulk))
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-card border border-brand/30 bg-brand-soft/60 px-3 py-2" data-bulk-bar hidden>
            <span class="text-label font-semibold text-brand"><span data-bulk-count>0</span> dipilih</span>
            <div class="flex flex-wrap items-center gap-1.5">
                {{ $bulk }}
                <button type="button" class="btn btn-ghost btn-sm" data-bulk-clear>Batal pilih</button>
            </div>
        </div>
    @endif

    <div class="table-data-wrap">
        <table class="table-data table-cards">
            <thead>
                <tr>
                    @if ($selectable)
                        <th scope="col" class="w-10 !pr-0">
                            <input type="checkbox" class="size-4 cursor-pointer" data-select-all aria-label="Pilih semua baris">
                        </th>
                    @endif
                    @foreach ($columns as $column)
                        @php
                            $label = is_array($column) ? $column['label'] : $column;
                            $align = is_array($column) ? ($column['align'] ?? 'left') : 'left';
                            $key = is_array($column) ? ($column['key'] ?? null) : null;
                        @endphp
                        <th scope="col" class="{{ $align === 'right' ? 'num' : '' }}"
                            @if ($key) data-sort="{{ $key }}" @endif>
                            {{ $label }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody data-datatable-body>
                <tr class="table-data-empty">
                    <td colspan="{{ count($columns) + ($selectable ? 1 : 0) }}">Memuat data…</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-label text-muted" data-datatable-footer>
        <div class="flex items-center gap-2">
            <label for="{{ $id }}-per-page" class="sr-only">Jumlah baris</label>
            <select id="{{ $id }}-per-page" class="input !min-h-8 !w-auto !py-1 text-label" data-datatable-per-page>
                @foreach ([25, 50, 75, 100] as $size)
                    <option value="{{ $size }}">{{ $size }}</option>
                @endforeach
            </select>
            <span data-datatable-info>Memuat…</span>
        </div>
        <nav aria-label="Navigasi halaman" data-datatable-pages class="flex items-center gap-1"></nav>
    </div>
</section>
