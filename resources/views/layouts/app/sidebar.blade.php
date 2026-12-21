@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
    @include('partials.head')
</head>

<body
    class="min-h-screen text-slate-700 dark:text-slate-200 font-sans antialiased selection:bg-brand-600 selection:text-white dark:selection:bg-brand-400 dark:selection:text-slate-950 transition-colors duration-300">

    {{-- Background layers --}}
    <div class="fixed inset-0 z-0 bg-slate-50 dark:bg-slate-950 transition-colors duration-300" aria-hidden="true"></div>
    <div class="pointer-events-none fixed inset-0 z-0 bg-texture-grid opacity-40 dark:opacity-20" aria-hidden="true"></div>

    {{-- Layout: sidebar + (header + main) --}}
    <div class="relative z-10 flex min-h-screen">

        {{-- ═══════════════════════════════════════════════════ --}}
        {{-- SIDEBAR — collapsible="true" untuk desktop collapse --}}
        {{-- ═══════════════════════════════════════════════════ --}}
        <flux:sidebar sticky collapsible="true"
            class="border-e border-slate-200 bg-white/95 backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900/95 transition-[width] duration-300 ease-in-out">
            <flux:sidebar.header>
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-3 min-w-0">
                    <div
                        class="w-9 h-9 shrink-0 rounded-full bg-white shadow-md shadow-slate-900/10 flex items-center justify-center overflow-hidden ring-1 ring-slate-200 dark:bg-slate-800 dark:shadow-brand-500/20 dark:ring-slate-700 transition-all duration-300">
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
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                {{-- Platform --}}
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')"
                        :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                {{-- Perizinan --}}
                @canany(['permissions.view', 'permission-extensions.view', 'permission-letters.view', 'violations.view'])
                    <flux:sidebar.group :heading="__('Perizinan')" class="grid mt-6">
                        @can('permissions.view')
                            <flux:sidebar.item icon="clipboard-document-list" href="#"
                                :current="request()->is('permissions*')" wire:navigate>
                                {{ __('Perizinan Santri') }}
                            </flux:sidebar.item>
                        @endcan

                        @can('permission-extensions.view')
                            <flux:sidebar.item icon="clock" href="#"
                                :current="request()->is('permission-extensions*')" wire:navigate>
                                {{ __('Perpanjangan Izin') }}
                            </flux:sidebar.item>
                        @endcan

                        @can('permission-letters.view')
                            <flux:sidebar.item icon="document-text" href="#"
                                :current="request()->is('permission-letters*')" wire:navigate>
                                {{ __('Surat Izin') }}
                            </flux:sidebar.item>
                        @endcan

                        @can('violations.view')
                            <flux:sidebar.item icon="exclamation-triangle" href="#"
                                :current="request()->is('violations*')" wire:navigate>
                                {{ __('Pelanggaran') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany

                {{-- Data Master --}}
                @hasanyrole('admin|kamtib|dok')
                    <flux:sidebar.group :heading="__('Data Master')" class="grid mt-6">
                        @hasanyrole('admin|kamtib')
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
                            <flux:sidebar.item icon="tag" href="{{ route('master.permission-types.index') }}"
                                :current="request()->is('master/permission-types*')" wire:navigate>
                                {{ __('Jenis Izin') }}
                            </flux:sidebar.item>
                        @endhasanyrole

                        @hasanyrole('admin|kamtib|dok')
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
                    <flux:sidebar.group :heading="__('Administrasi')" class="grid mt-6">
                        <flux:sidebar.item icon="users" href="#"
                            :current="request()->is('admin/users*')" wire:navigate>
                            {{ __('Pengguna') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="key" href="#"
                            :current="request()->is('admin/roles*')" wire:navigate>
                            {{ __('Peran & Akses') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endrole
            </flux:sidebar.nav>

            <flux:spacer />
        </flux:sidebar>

        {{-- ═══════════════════════════════════════════════════ --}}
        {{-- MAIN COLUMN --}}
        {{-- ═══════════════════════════════════════════════════ --}}
        <div class="flex-1 min-w-0 flex flex-col">

            {{-- HEADER --}}
            <flux:header
                class="shrink-0 border-b border-slate-200 bg-white/80 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/80 transition-colors duration-300">
                <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
                <h1
                    class="font-display text-lg font-extrabold tracking-tight text-slate-900 dark:text-white truncate transition-colors duration-300 lg:text-xl">
                    {{ $title ?? __('Dashboard') }}
                </h1>
                <flux:spacer />
                <div class="hidden lg:block">
                    <x-desktop-user-menu :name="auth()->user()->full_name" />
                </div>
                <flux:dropdown position="top" align="end" class="lg:hidden">
                    <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />
                    <flux:menu>
                        <flux:menu.radio.group>
                            <div class="p-0 text-sm font-normal">
                                <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                    <flux:avatar :name="auth()->user()->full_name" :initials="auth()->user()->initials()" />
                                    <div class="grid flex-1 text-start text-sm leading-tight">
                                        <flux:heading class="truncate">{{ auth()->user()->full_name }}</flux:heading>
                                        <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                    </div>
                                </div>
                            </div>
                        </flux:menu.radio.group>
                        <flux:menu.separator />
                        <flux:menu.radio.group>
                            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                                {{ __('Settings') }}
                            </flux:menu.item>
                        </flux:menu.radio.group>
                        <flux:menu.separator />
                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer" data-test="logout-button">
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </flux:header>

            {{-- MAIN CONTENT --}}
            <main class="bg-texture-grid bg-glow-corner flex-1 min-w-0 flex flex-col">
                {{ $slot }}
            </main>
        </div>
    </div>

    @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts
</body>

</html>