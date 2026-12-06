<x-layouts.guest page="login" title="Masuk" :scene="true">
    <div class="card">
        <div class="card-body p-5 sm:p-6">
            <div class="mb-4">
                <h1 class="!text-ink text-2xl font-semibold tracking-tight">Selamat datang kembali</h1>
                <p class="mt-1 text-muted">Masuk dengan username atau email akun Anda.</p>
            </div>

            <form id="login-form" action="{{ route('login.attempt') }}" method="POST" class="auth-form space-y-3.5" novalidate>
                @csrf

                <div class="space-y-1">
                    <label for="login" class="label">Username atau email</label>
                    <div class="input-icon">
                        <i class="fa-regular fa-user" aria-hidden="true"></i>
                        <input id="login" name="login" type="text" class="input" autocomplete="username"
                            autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus
                            placeholder="nama@perusahaan.com" value="{{ old('login') }}"
                            @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                    </div>
                    @error('login')
                        <p id="login-error" class="form-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ $message }}
                        </p>
                    @enderror
                </div>

                <x-password-input name="password" label="Password" :required="true" autocomplete="current-password" icon="fa-solid fa-lock" />

                <label class="inline-flex min-h-8 cursor-pointer items-center gap-2.5">
                    <input type="checkbox" name="remember" value="1" class="size-5 accent-brand md:size-4">
                    <span>Ingat saya di perangkat ini</span>
                </label>

                <button type="submit" class="btn btn-primary btn-lg w-full">
                    <span data-label>Masuk</span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </div>
</x-layouts.guest>
