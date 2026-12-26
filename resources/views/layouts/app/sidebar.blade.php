@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-slate-50 dark:bg-slate-950 text-slate-700 dark:text-slate-200 font-sans antialiased">

    {{-- SIDEBAR --}}
    <flux:sidebar sticky collapsible="mobile"
        class="border-e border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <flux:sidebar.header>
            <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-3 min-w-0">
                <div
                    class="w-9 h-9 shrink-0 rounded-full bg-white shadow-sm flex items-center justify-center overflow-hidden ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                    <img src="{{ asset('images/logo.webp') }}" alt="Logo Annuqayah Latee"
                        class="w-full h-full object-cover">
                </div>
                <div class="flex flex-col min-w-0">
                    <span class="text-sm font-bold text-slate-900 dark:text-white truncate">Annuqayah Latee</span>
                    <span class="text-[9px] uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400 truncate">
                        Perizinan Santri
                    </span>
                </div>
            </a>

            {{-- Tombol tutup khusus mobile --}}
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        <flux:sidebar.nav>
            {{-- Platform --}}
            <flux:sidebar.group :heading="__('Platform')" class="grid">
                <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')"
                    wire:navigate>
                    {{ __('Dashboard') }}
                </flux:sidebar.item>
            </flux:sidebar.group>

            {{-- Perizinan --}}
            @canany(['permissions.view', 'permission-extensions.view', 'permission-letters.view', 'violations.view'])
                <flux:sidebar.group :heading="__('Perizinan')" class="grid mt-4">
                    @can('permissions.view')
                        <flux:sidebar.item icon="clipboard-document-list" href="{{ route('permissions.index') }}"
                            :current="request()->is('permissions*')" wire:navigate>
                            {{ __('Perizinan Santri') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('permission-extensions.view')
                        <flux:sidebar.item icon="clock" href="{{ route('permission-extensions.index') }}"
                            :current="request()->is('permission-extensions*')" wire:navigate>
                            {{ __('Perpanjangan Izin') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('permission-letters.view')
                        <flux:sidebar.item icon="document-text" href="{{ route('permission-letters.index') }}"
                            :current="request()->is('permission-letters*')" wire:navigate>
                            {{ __('Surat Izin') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('violations.view')
                        <flux:sidebar.item icon="exclamation-triangle" href="{{ route('santri-violations.index') }}"
                            :current="request()->is('violations*')" wire:navigate>
                            {{ __('Pelanggaran') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            @endcanany

            {{-- Data Master --}}
            @hasanyrole('admin|kamtib|dok|bk')
                <flux:sidebar.group :heading="__('Data Master')" class="grid mt-4">
                    @hasanyrole('admin|kamtib|dok|bk')
                        <flux:sidebar.item icon="building-library" href="{{ route('master.formal-institutions.index') }}"
                            :current="request()->is('master/formal-institutions*')" wire:navigate>
                            {{ __('Lembaga Formal') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="rectangle-group" href="{{ route('master.classes.index') }}"
                            :current="request()->is('master/classes*')" wire:navigate>
                            {{ __('Kelas') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-office-2" href="{{ route('master.areas.index') }}"
                            :current="request()->is('master/areas*')" wire:navigate>
                            {{ __('Asrama / Area') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="academic-cap" href="{{ route('master.santris.index') }}"
                            :current="request()->is('master/santris*')" wire:navigate>
                            {{ __('Santri') }}
                        </flux:sidebar.item>
                    @endhasanyrole

                    @hasanyrole('admin|kamtib')
                        <flux:sidebar.item icon="tag" href="{{ route('master.permission-types.index') }}"
                            :current="request()->is('master/permission-types*')" wire:navigate>
                            {{ __('Jenis Izin') }}
                        </flux:sidebar.item>
                    @endhasanyrole

                    @hasanyrole('admin|dok')
                        <flux:sidebar.item icon="heart" href="{{ route('master.service-types.index') }}"
                            :current="request()->is('master/service-types*')" wire:navigate>
                            {{ __('Jenis Layanan') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-check" href="{{ route('master.anamnesias.index') }}"
                            :current="request()->is('master/anamnesias*')" wire:navigate>
                            {{ __('Anamnesa') }}
                        </flux:sidebar.item>
                    @endhasanyrole
                </flux:sidebar.group>
            @endhasanyrole

            {{-- Administrasi --}}
            @role('admin')
                <flux:sidebar.group :heading="__('Administrasi')" class="grid mt-4">
                    <flux:sidebar.item icon="users" href="{{ route('admin.users.index') }}" :current="request()->is('admin/users*')" wire:navigate>
                        {{ __('Pengguna') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="key" href="{{ route('admin.roles.index') }}" :current="request()->is('admin/roles*')" wire:navigate>
                        {{ __('Peran & Akses') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            @endrole
        </flux:sidebar.nav>

        <flux:spacer />
    </flux:sidebar>

    {{-- HEADER --}}
    <flux:header sticky
        class="sticky top-0 z-20 border-b border-slate-200/70 bg-white/65 shadow-sm shadow-slate-900/5 backdrop-blur-xl backdrop-saturate-150 transition-colors duration-300 dark:border-slate-700/50 dark:bg-slate-900/65 dark:shadow-black/20">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <h1 class="font-display text-base sm:text-lg lg:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
            {{ $title ?? __('Dashboard') }}
        </h1>

        <flux:spacer />

        <button type="button" x-data
            x-on:click="$flux.appearance = $flux.appearance === 'dark' ? 'light' : 'dark'"
            :aria-label="$flux.appearance === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
            class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl cursor-pointer mx-2
                bg-white/80 border border-slate-200/80 shadow-sm shadow-emerald-500/15 backdrop-blur-sm
                text-slate-500 transition hover:bg-white
                dark:bg-slate-800/70 dark:border-slate-700/80 dark:text-slate-400 dark:hover:bg-slate-800">
            {{-- Ikon bulan (light mode) --}}
            <svg x-show="$flux.appearance !== 'dark'" class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
            </svg>
            {{-- Ikon matahari (dark mode) --}}
            <svg x-show="$flux.appearance === 'dark'" x-cloak class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
            </svg>
        </button>

        <x-desktop-user-menu class="ms-1" avatar="{{ auth()->user()->avatar }}" />
    </flux:header>

    {{-- MAIN CONTENT (wajib pakai <flux:main> agar grid Flux aktif) --}}
    <flux:main class="bg-texture-grid bg-glow-corner p-3 sm:p-5 lg:p-6">
        <x-impersonation.banner />
        {{ $slot }}
    </flux:main>
    @if (app(\App\Services\ImpersonationService::class)->canUseSwitcher())
        <livewire:impersonation.switch-account wire:key="modal-switch-account" />
    @endif
    
    @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts
</body>

</html>