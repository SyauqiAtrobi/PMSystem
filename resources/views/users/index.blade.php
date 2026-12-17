@extends('layouts.dashboard')

@section('title', 'Pengguna')
@php
    $page = 'users';
    $heading = 'Pengguna & Hak Akses';
    $tabs = ($canManageUsers ? ['users' => 'Pengguna'] : []) + ($canManageRoles ? ['roles' => 'Hak Akses'] : []);
    $currentTab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : array_key_first($tabs);
@endphp

@section('content')
    <x-tabs :tabs="$tabs" :current="$currentTab" />

    @if ($canManageUsers)
        <section data-tab-panel="users" class="space-y-4" aria-label="Pengguna" @if ($currentTab !== 'users') hidden @endif>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-live="polite">
                <x-stat-card label="Total pengguna" value="—" icon="fa-users" tone="brand" data-user-total />
                <x-stat-card label="Aktif" value="—" icon="fa-user-check" tone="teal" data-user-active />
                <x-stat-card class="col-span-2 sm:col-span-1" label="Nonaktif" value="—" icon="fa-user-slash" tone="amber" data-user-inactive />
            </div>
            <x-data-table id="users-table" :url="route('users.data')" search-placeholder="Cari nama, username, WA, telegram"
                :columns="[['label' => 'Nama', 'key' => 'name'], ['label' => 'Username', 'key' => 'username'], 'Kontak (WA & Telegram)', 'Peran', 'Status', 'Aksi']"
                empty="Tidak ada pengguna.">
                <x-slot:filters>
                    <select data-filter="role_id" class="input filter" aria-label="Peran">
                        <option value="">Semua peran</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->label }}</option>
                        @endforeach
                    </select>
                    <select data-filter="status" class="input filter" aria-label="Status">
                        <option value="">Semua status</option>
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </x-slot:filters>
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-user-create>
                        <i class="fa-solid fa-user-plus" aria-hidden="true"></i> Tambah pengguna
                    </button>
                </x-slot:actions>
            </x-data-table>
        </section>
    @endif

    @if ($canManageRoles)
        <section data-tab-panel="roles" class="space-y-4" aria-label="Hak Akses" @if ($currentTab !== 'roles') hidden @endif>
            @foreach ($roles as $role)
                @php
                    $locked = $role->name === \App\Enums\RoleName::SuperAdmin->value;
                    $granted = $locked ? [] : $role->permissions->pluck('permission')->all();
                @endphp
                <form id="role-form-{{ $role->id }}" class="card" action="{{ route('roles.permissions', $role) }}" method="POST" @unless ($locked) data-role-permissions @endunless>
                    @method('PUT')
                    <div class="card-header">
                        <h2><i class="fa-solid {{ $locked ? 'fa-user-shield' : 'fa-user-gear' }} text-brand" aria-hidden="true"></i> {{ $role->label }}</h2>
                        @if ($locked)
                            <span class="badge badge-info">Penuh dan terkunci</span>
                        @else
                            <span class="badge badge-warning" data-unsaved role="status" hidden><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Belum disimpan</span>
                        @endif
                    </div>
                    <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($permissionGroups as $group => $permissions)
                            <fieldset class="perm-group">
                                <legend class="perm-legend">{{ $group }}</legend>
                                @foreach ($permissions as $permission)
                                    <label class="flex min-h-11 items-center gap-2 md:min-h-8">
                                        <input type="checkbox" name="permissions[]" value="{{ $permission['value'] }}" class="size-4 shrink-0"
                                            @checked($locked || in_array($permission['value'], $granted, true)) @disabled($locked)>
                                        <span>{{ $permission['label'] }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                    @unless ($locked)
                        <div class="card-footer">
                            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan hak akses {{ $role->label }}</span></button>
                        </div>
                    @endunless
                </form>
            @endforeach
        </section>
    @endif

    @if ($canManageUsers)
        <x-modal id="user-modal" title="Tambah pengguna">
            <form id="user-form" method="POST" action="{{ route('users.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <x-form-field id="user-name" name="name" label="Nama lengkap" :required="true" />
                <div class="space-y-1">
                    <label for="user-username" class="label">Username <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="user-username" name="username" class="input" required autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="user-username-help">
                    <p id="user-username-help" class="text-label text-muted">Huruf kecil, angka, titik, garis bawah, atau strip. Tanpa spasi dan @.</p>
                </div>
                <x-phone-input id="user-phone" name="phone" label="Nomor WhatsApp" help="Digunakan untuk notifikasi & integrasi WhatsApp." />
                <div class="space-y-1">
                    <label for="user-telegram" class="label">Akun Telegram</label>
                    <input id="user-telegram" name="telegram_username" class="input" placeholder="contoh: @username_tele" autocomplete="off" autocapitalize="none" spellcheck="false">
                    <p class="text-label text-muted">Username Telegram untuk integrasi notifikasi ke depannya.</p>
                </div>
                <x-form-field id="user-email" name="email" label="Email (opsional)" type="email" />
                <x-form-field id="user-role" name="role_id" label="Peran" type="select" :required="true"
                    :options="['' => 'Pilih peran'] + $assignableRoles->pluck('label', 'id')->all()" />
                <div data-password-field>
                    <x-password-input id="user-password" name="password" label="Password" autocomplete="new-password" :required="true" help="Minimal 8 karakter." />
                </div>
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan</span></button>
            </form>
        </x-modal>

        <x-modal id="user-password-modal" title="Atur ulang password" size="sm">
            <form id="user-password-form" method="POST" class="space-y-3" data-dirty-guard novalidate>
                @method('PATCH')
                <p class="order-alert" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Password baru untuk <strong id="user-password-name"></strong>. Sesi lain milik akun ini akan berakhir.</span></p>
                <x-password-input id="user-new-password" name="password" label="Password baru" autocomplete="new-password" :required="true" help="Minimal 8 karakter." />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-key" aria-hidden="true"></i> <span data-label>Simpan password</span></button>
            </form>
        </x-modal>
    @endif
@endsection
