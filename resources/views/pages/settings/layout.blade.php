<div x-data="{ activeTab: 'account' }" class="w-full space-y-5">
    {{-- Tab Bar: Account & Sistem --}}
    <div role="tablist" aria-label="Kategori Pengaturan"
        class="inline-flex w-full items-center gap-1 rounded-2xl border border-slate-200/80 bg-white/90 p-1.5 shadow-sm backdrop-blur-sm sm:w-auto dark:border-slate-800 dark:bg-slate-900/90">
        <button
            type="button"
            role="tab"
            :aria-selected="activeTab === 'account'"
            x-on:click="activeTab = 'account'"
            :class="activeTab === 'account'
                ? 'bg-brand-700 text-white shadow-sm dark:bg-brand-400 dark:text-brand-950'
                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white'"
            class="inline-flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition sm:flex-none">
            <flux:icon.user-circle class="size-4" />
            <span>Account</span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="activeTab === 'sistem'"
            x-on:click="activeTab = 'sistem'"
            :class="activeTab === 'sistem'
                ? 'bg-brand-700 text-white shadow-sm dark:bg-brand-400 dark:text-brand-950'
                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white'"
            class="inline-flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition sm:flex-none">
            <flux:icon.cog-6-tooth class="size-4" />
            <span>Sistem</span>
            <span
                :class="activeTab === 'sistem'
                    ? 'bg-white/20 text-white dark:bg-brand-950/15 dark:text-brand-950'
                    : 'bg-slate-200/80 text-slate-500 dark:bg-slate-700/80 dark:text-slate-300'"
                class="rounded-full px-1.5 py-0.5 text-[9.5px] font-bold uppercase tracking-wide">
                Segera
            </span>
        </button>
    </div>

    {{-- Panel Tab: Account --}}
    <div role="tabpanel" x-show="activeTab === 'account'" x-transition.opacity.duration.150ms class="w-full">
        {{ $slot }}
    </div>

    {{-- Panel Tab: Sistem (tambahkan konten nanti lewat <x-slot:sistem>) --}}
    <div role="tabpanel" x-show="activeTab === 'sistem'" x-cloak x-transition.opacity.duration.150ms class="w-full">
        @isset($sistem)
            {{ $sistem }}
        @else
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white/80 p-10 text-center dark:border-slate-700 dark:bg-slate-900/60">
                <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500">
                    <flux:icon.cog-6-tooth class="size-6" />
                </div>
                <h3 class="font-display text-sm font-bold text-slate-800 dark:text-slate-100">Pengaturan Sistem</h3>
                <p class="mx-auto mt-1 max-w-sm text-xs leading-5 text-slate-500 dark:text-slate-400">
                    Belum ada pengaturan sistem yang ditambahkan pada halaman ini.
                </p>
            </div>
        @endisset
    </div>
</div>