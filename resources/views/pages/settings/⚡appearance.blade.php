<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pengaturan Tampilan')] class extends Component {
    public bool $embedded = false;
}; ?>

<div class="w-full">
    @if (! $embedded)
        <x-pages::settings.layout>
    @endif

    <section x-data class="space-y-3.5 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900">
        <header class="flex items-center gap-2">
            <flux:icon.paint-brush class="size-4 text-teal-600 dark:text-teal-400" />
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Tampilan Antarmuka
            </h3>
            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
        </header>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            {{-- Terang --}}
            <button type="button"
                x-on:click="$flux.appearance = 'light'"
                :aria-pressed="$flux.appearance === 'light'"
                :class="$flux.appearance === 'light'
                    ? 'border-brand-600 ring-2 ring-brand-600/20 dark:border-brand-400 dark:ring-brand-400/25'
                    : 'border-slate-200 hover:border-slate-300 dark:border-slate-700/80 dark:hover:border-slate-600'"
                class="group flex cursor-pointer flex-col overflow-hidden rounded-2xl border bg-slate-50/70 p-2 text-left transition active:scale-[0.98] dark:bg-slate-800/40">
                <div class="h-16 w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100 p-1.5">
                    <div class="flex h-full gap-1.5">
                        <div class="w-1/4 rounded bg-white shadow-xs"></div>
                        <div class="flex flex-1 flex-col gap-1.5">
                            <div class="h-2.5 rounded bg-white shadow-xs"></div>
                            <div class="flex-1 rounded bg-white p-1 shadow-xs">
                                <div class="h-1.5 w-2/3 rounded bg-slate-300"></div>
                                <div class="mt-1 h-1.5 w-1/2 rounded bg-teal-400/70"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-2 flex items-center justify-between gap-2 px-0.5">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                        <flux:icon.sun class="size-3.5 text-amber-500" />
                        Terang
                    </span>
                    <flux:icon.check-circle x-show="$flux.appearance === 'light'" x-cloak variant="solid"
                        class="size-4 text-brand-600 dark:text-brand-400" />
                </div>
            </button>

            {{-- Gelap --}}
            <button type="button"
                x-on:click="$flux.appearance = 'dark'"
                :aria-pressed="$flux.appearance === 'dark'"
                :class="$flux.appearance === 'dark'
                    ? 'border-brand-600 ring-2 ring-brand-600/20 dark:border-brand-400 dark:ring-brand-400/25'
                    : 'border-slate-200 hover:border-slate-300 dark:border-slate-700/80 dark:hover:border-slate-600'"
                class="group flex cursor-pointer flex-col overflow-hidden rounded-2xl border bg-slate-50/70 p-2 text-left transition active:scale-[0.98] dark:bg-slate-800/40">
                <div class="h-16 w-full overflow-hidden rounded-xl border border-slate-700 bg-slate-950 p-1.5">
                    <div class="flex h-full gap-1.5">
                        <div class="w-1/4 rounded bg-slate-900 ring-1 ring-slate-800"></div>
                        <div class="flex flex-1 flex-col gap-1.5">
                            <div class="h-2.5 rounded bg-slate-900 ring-1 ring-slate-800"></div>
                            <div class="flex-1 rounded bg-slate-900 p-1 ring-1 ring-slate-800">
                                <div class="h-1.5 w-2/3 rounded bg-slate-600"></div>
                                <div class="mt-1 h-1.5 w-1/2 rounded bg-teal-400/80"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-2 flex items-center justify-between gap-2 px-0.5">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                        <flux:icon.moon class="size-3.5 text-indigo-400" />
                        Gelap
                    </span>
                    <flux:icon.check-circle x-show="$flux.appearance === 'dark'" x-cloak variant="solid"
                        class="size-4 text-brand-600 dark:text-brand-400" />
                </div>
            </button>

            {{-- Sistem --}}
            <button type="button"
                x-on:click="$flux.appearance = 'system'"
                :aria-pressed="$flux.appearance === 'system'"
                :class="$flux.appearance === 'system'
                    ? 'border-brand-600 ring-2 ring-brand-600/20 dark:border-brand-400 dark:ring-brand-400/25'
                    : 'border-slate-200 hover:border-slate-300 dark:border-slate-700/80 dark:hover:border-slate-600'"
                class="group flex cursor-pointer flex-col overflow-hidden rounded-2xl border bg-slate-50/70 p-2 text-left transition active:scale-[0.98] dark:bg-slate-800/40">
                <div class="grid h-16 w-full grid-cols-2 overflow-hidden rounded-xl border border-slate-300 dark:border-slate-700">
                    <div class="bg-slate-100 p-1.5">
                        <div class="h-full rounded bg-white p-1 shadow-xs">
                            <div class="h-1.5 w-full rounded bg-slate-300"></div>
                            <div class="mt-1 h-1.5 w-2/3 rounded bg-teal-400/70"></div>
                        </div>
                    </div>
                    <div class="bg-slate-950 p-1.5">
                        <div class="h-full rounded bg-slate-900 p-1 ring-1 ring-slate-800">
                            <div class="h-1.5 w-full rounded bg-slate-600"></div>
                            <div class="mt-1 h-1.5 w-2/3 rounded bg-teal-400/80"></div>
                        </div>
                    </div>
                </div>
                <div class="mt-2 flex items-center justify-between gap-2 px-0.5">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                        <flux:icon.computer-desktop class="size-3.5 text-sky-500" />
                        Sistem
                    </span>
                    <flux:icon.check-circle x-show="$flux.appearance === 'system'" x-cloak variant="solid"
                        class="size-4 text-brand-600 dark:text-brand-400" />
                </div>
            </button>
        </div>

        <p class="text-[10.5px] text-slate-400 dark:text-slate-500">
            Klik salah satu kartu untuk mengganti tema. Pilihan disimpan otomatis di perangkat ini.
        </p>
    </section>

    @if (! $embedded)
        </x-pages::settings.layout>
    @endif
</div>