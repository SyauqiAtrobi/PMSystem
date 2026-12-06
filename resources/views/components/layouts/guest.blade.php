@props(['page' => '', 'title' => 'Masuk', 'split' => false, 'scene' => false])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ rtrim(parse_url(url('/'), PHP_URL_PATH) ?? '', '/') }}">
    <title>{{ $title }} · {{ \App\Models\Setting::appName() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@if ($scene)
    <body data-page="{{ $page }}" class="scene">
        <div class="scene-bg" aria-hidden="true">
            <span class="scene-slide" style="background-image: url('https://nouvity.com/wp-content/uploads/2025/06/Asset-3.png')"></span>
            <span class="scene-slide scene-slide-alt" style="background-image: url('https://nouvity.com/wp-content/uploads/2025/06/Asset-6.png')"></span>
        </div>

        <main class="scene-main">
            <div class="guest-enter w-full max-w-sm">
                <div class="mb-4 flex justify-center text-white">
                    <span class="grid size-11 place-items-center rounded-card bg-white/15 text-xl backdrop-blur" aria-hidden="true">
                        <i class="fa-solid fa-layer-group"></i>
                    </span>
                </div>

                {{ $slot }}

                <p class="mt-4 text-center text-label text-white/70">
                    &copy; {{ now()->year }} {{ \App\Models\Setting::appName() }}
                </p>
            </div>
        </main>

        <x-toast />
    </body>
@elseif ($split)
    <body data-page="{{ $page }}" class="min-h-screen">
        <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] xl:grid-cols-[minmax(0,1fr)_minmax(0,34rem)]">
            <aside class="relative hidden overflow-hidden bg-linear-to-br from-brand-dark to-brand text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div class="guest-orb pointer-events-none absolute -right-24 -top-24 size-80 rounded-full bg-white/5" aria-hidden="true"></div>
                <div class="guest-orb-slow pointer-events-none absolute -bottom-32 -left-20 size-96 rounded-full bg-white/5" aria-hidden="true"></div>
                <div class="guest-enter-delay relative flex h-full flex-col justify-between">{{ $aside }}</div>
            </aside>

            <main class="flex flex-col justify-center px-4 py-8 sm:px-8">
                <div class="guest-enter mx-auto w-full max-w-sm">
                    <div class="mb-8 flex items-center gap-3 lg:hidden">
                        <span class="grid size-10 place-items-center rounded-card bg-brand text-white" aria-hidden="true">
                            <i class="fa-solid fa-layer-group"></i>
                        </span>
                        <span class="text-title font-semibold">{{ \App\Models\Setting::appName() }}</span>
                    </div>

                    {{ $slot }}

                    <p class="mt-8 text-center text-label text-muted">
                        &copy; {{ now()->year }} {{ \App\Models\Setting::appName() }}
                    </p>
                </div>
            </main>
        </div>

        <x-toast />
    </body>
@else
    <body data-page="{{ $page }}" class="grid min-h-screen place-items-center p-4">
        <main class="w-full max-w-sm">
            {{ $slot }}
        </main>

        <x-toast />
    </body>
@endif
</html>
