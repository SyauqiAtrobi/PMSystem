@extends('layouts.dashboard')

@section('title', 'Profil')
@section('page', 'profile')
@section('heading', 'Profil Saya')

@section('content')
    <div class="grid items-start gap-4 lg:grid-cols-2">
        <form id="profile-form" action="{{ route('profile.update') }}" method="POST" class="card" novalidate>
            @csrf
            @method('PUT')
            <div class="card-header"><h2>Data diri</h2></div>
            <div class="card-body space-y-3">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="label">Username</dt>
                        <dd class="break-all">{{ $user->username ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="label">Email</dt>
                        <dd class="break-all">{{ $user->email ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="label">Peran</dt>
                        <dd>{{ $user->roleLabel() }}</dd>
                    </div>
                </dl>
                <p class="text-label text-muted">Username, email, dan peran hanya dapat diubah oleh pengelola pengguna.</p>
                <x-form-field name="name" label="Nama lengkap" :value="$user->name" :required="true" />
                <x-phone-input name="phone" label="Nomor WhatsApp" :value="$user->phone" />
                <x-form-field name="telegram_username" label="Akun Telegram" :value="$user->telegram_username ? '@'.$user->telegram_username : ''" placeholder="@username_tele" />
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary"><span data-label>Simpan profil</span></button>
            </div>
        </form>

        <form id="password-form" action="{{ route('profile.password') }}" method="POST" class="card" novalidate>
            @csrf
            @method('PUT')
            <div class="card-header"><h2>Ubah password</h2></div>
            <div class="card-body space-y-3">
                <x-password-input name="current_password" label="Password lama" :required="true" />
                <x-password-input name="password" label="Password baru" :required="true"
                    autocomplete="new-password" help="Minimal 8 karakter. Sesi Anda di perangkat lain akan berakhir." />
                <x-password-input name="password_confirmation" label="Ulangi password baru" :required="true"
                    autocomplete="new-password" />
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary"><span data-label>Ubah password</span></button>
            </div>
        </form>
    </div>
@endsection
