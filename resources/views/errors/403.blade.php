<x-layouts.guest page="error" title="Akses ditolak">
    <div class="card">
        <div class="card-body space-y-3 text-center">
            <i class="fa-solid fa-lock text-3xl text-muted" aria-hidden="true"></i>
            <h1 class="text-xl font-semibold">Akses ditolak</h1>
            <p class="text-muted">Anda tidak memiliki izin untuk membuka halaman ini. Bila Anda merasa seharusnya bisa, hubungi Super Admin.</p>
            <div class="flex flex-wrap justify-center gap-2">
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn btn-primary">
                    {{ auth()->check() ? 'Kembali ke dashboard' : 'Ke halaman masuk' }}
                </a>
            </div>
        </div>
    </div>
</x-layouts.guest>
