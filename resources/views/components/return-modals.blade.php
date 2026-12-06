{{-- Dipakai halaman Retur, detail retur, dan tab Retur & Refund pada proyek. Isi diatur resources/js/pages/returns.js. --}}
@props(['projects' => [], 'canReturns' => false, 'canRefunds' => false, 'canSeeAmounts' => false])

@php
    $openProjects = collect($projects)->reject(fn ($project) => $project->isLocked());
    $projectOptions = $openProjects->mapWithKeys(fn ($project) => [$project->id => $project->code.' · '.$project->name])->all();
    $projectOptions = count($projectOptions) === 1 ? $projectOptions : ['' => 'Pilih proyek'] + $projectOptions;
@endphp

@if ($canReturns)
    <x-modal id="return-modal" title="Catat retur">
        <form id="return-form" method="POST" action="{{ route('returns.store') }}" class="space-y-3" data-dirty-guard novalidate>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form-field id="return-type" name="type" label="Jenis retur" type="select" :options="['supplier' => 'Ke supplier', 'pelanggan' => 'Dari pelanggan']" :required="true" />
                <x-searchable-select id="return-project" name="project_id" label="Proyek" placeholder="Pilih proyek" :required="true">
                    @foreach ($projectOptions as $value => $text)
                        <option value="{{ $value }}">{{ $text }}</option>
                    @endforeach
                </x-searchable-select>
            </div>
            <x-searchable-select id="return-item" name="expense_item_id" label="Barang" placeholder="Pilih barang" :required="true" aria-describedby="return-item-help" />
            <p id="return-item-help" class="-mt-2 text-label text-muted" aria-live="polite"></p>
            <label class="inline-flex min-h-11 items-center gap-2" data-return-undelivered hidden>
                <input type="checkbox" name="is_undelivered" value="1" class="size-5"> Barang tidak jadi dikirim supplier
            </label>
            <div data-return-condition hidden>
                <x-form-field id="return-condition" name="condition" label="Kondisi barang" type="select" :required="true"
                    :options="collect(\App\Enums\ReturnCondition::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="space-y-1">
                    <label for="return-qty" class="label">Qty <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="return-qty" name="qty" type="number" inputmode="numeric" min="1" class="input text-right" required>
                </div>
                <x-form-field id="return-date" name="return_date" label="Tanggal retur" type="date" :value="today()->toDateString()" :required="true" />
                <x-form-field id="return-resolution" name="resolution" label="Penyelesaian" type="select" :required="true"
                    :options="collect(\App\Enums\ReturnResolution::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
                @if ($canSeeAmounts)
                    <div data-return-credit>
                        <x-money-input id="return-credit" name="credit_amount" label="Nilai refund" help="Terisi qty × harga satuan. Dapat dikurangi." />
                    </div>
                @endif
            </div>
            <x-form-field id="return-reason" name="reason" label="Alasan" type="textarea" :required="true" />
            <p class="order-alert" data-tone="info" data-return-impact aria-live="polite"></p>
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan retur</span></button>
        </form>
    </x-modal>
@endif

@if ($canRefunds)
    <x-modal id="realize-modal" title="Realisasikan refund">
        <form id="realize-form" method="POST" class="space-y-3" data-dirty-guard novalidate>
            @method('PATCH')
            <p class="ship-modal-head"><span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-hand-holding-dollar"></i></span><span class="min-w-0 flex-1 font-semibold tabular-nums break-words" data-realize-label></span></p>
            <x-form-field id="realize-date" name="realized_date" label="Tanggal realisasi" type="date" :required="true" />
            @if ($canSeeAmounts)
                <x-file-dropzone label="Bukti transfer" :max-mb="\App\Models\Setting::uploadLimitMb()" />
            @endif
            <p class="order-alert" data-tone="info" data-realize-impact></p>
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <span data-label>Realisasikan</span></button>
        </form>
    </x-modal>

    @if ($canSeeAmounts && $openProjects->isNotEmpty())
        <x-modal id="refund-modal" title="Refund tanpa retur">
            <form id="refund-form" method="POST" action="{{ route('refunds.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <x-searchable-select id="refund-project" name="project_id" label="Proyek" placeholder="Pilih proyek" :required="true">
                    @foreach ($projectOptions as $value => $text)
                        <option value="{{ $value }}">{{ $text }}</option>
                    @endforeach
                </x-searchable-select>
                <x-form-field id="refund-kind" name="kind" label="Jenis" type="select" :options="['pembatalan' => 'Pembatalan', 'kompensasi' => 'Kompensasi']" :required="true"
                    help="Kompensasi langsung tercatat sebagai kerugian proyek. Kas berkurang setelah refund direalisasikan." />
                <x-money-input id="refund-amount" name="amount" label="Nominal" :required="true" />
                <x-form-field id="refund-notes" name="notes" label="Catatan" type="textarea" />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan refund</span></button>
            </form>
        </x-modal>
    @endif
@endif
