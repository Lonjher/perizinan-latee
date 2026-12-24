@php
    $service = new \App\Services\ImpersonationService();
@endphp

@if ($service->isImpersonating())
    @php
        $admin = $service->impersonator();
        $active = auth()->user();
        $activeName = $active?->full_name ?: ($active?->username ?: $active?->email);
        $adminName = $admin?->full_name ?: ($admin?->username ?: 'Admin');
        $activeRoles = $active?->getRoleNames()->map(fn (string $r) => strtoupper($r))->implode(', ');
    @endphp

    <div role="status"
        class="sticky top-16 z-30 mb-5 overflow-hidden rounded-2xl border border-amber-300/80 bg-amber-50/85 text-xs text-amber-950 shadow-lg shadow-amber-900/5 backdrop-blur-xl backdrop-saturate-150 transition-colors duration-300 dark:border-amber-700/60 dark:bg-amber-950/80 dark:text-amber-100 dark:shadow-black/30">
        {{-- Garis aksen gradien di sisi atas --}}
        <div aria-hidden="true"
            class="h-0.5 w-full bg-gradient-to-r from-amber-400 via-orange-400 to-amber-500 dark:from-amber-500 dark:via-orange-500 dark:to-amber-400">
        </div>

        {{-- Efek cahaya dekoratif (terpotong rapi mengikuti rounded-2xl) --}}
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-amber-400/25 blur-2xl dark:bg-amber-500/20">
        </div>
        <div aria-hidden="true"
            class="pointer-events-none absolute -bottom-10 left-12 h-24 w-24 rounded-full bg-orange-400/15 blur-2xl dark:bg-orange-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            {{-- Info Akun Aktif --}}
            <div class="flex min-w-0 items-center gap-3">
                <div
                    class="relative flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-500 text-white shadow-sm shadow-amber-500/30 ring-1 ring-white/30">
                    <flux:icon.arrows-right-left class="size-4" />
                    <span class="absolute -right-0.5 -top-0.5 flex size-2.5">
                        <span
                            class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                        <span
                            class="relative inline-flex size-2.5 rounded-full bg-emerald-500 ring-2 ring-amber-50 dark:ring-amber-950"></span>
                    </span>
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span
                            class="text-[10px] font-bold uppercase tracking-[0.14em] text-amber-700 dark:text-amber-400">
                            Mode Switch Akun
                        </span>
                        @if ($activeRoles)
                            <span
                                class="inline-flex items-center rounded-full bg-amber-200/80 px-2 py-0.5 text-[9.5px] font-bold tracking-wide text-amber-900 ring-1 ring-amber-300/60 dark:bg-amber-900/80 dark:text-amber-200 dark:ring-amber-700/60">
                                {{ $activeRoles }}
                            </span>
                        @endif
                    </div>

                    <p class="mt-0.5 truncate text-xs text-amber-950 dark:text-amber-50">
                        Masuk sebagai <strong class="font-bold">{{ $activeName }}</strong>
                        <span class="text-amber-800/75 dark:text-amber-300/75">
                            · Akun asli: <span class="font-medium">{{ $adminName }}</span>
                        </span>
                    </p>
                </div>
            </div>

            {{-- Tombol Aksi --}}
            <div class="flex shrink-0 items-center gap-2 sm:ms-3">
                @if ($service->canUseSwitcher())
                    <button type="button" x-data
                        x-on:click="Livewire.dispatch('open-switch-account')"
                        class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-amber-300/90 bg-white/90 px-3 py-1.5 text-[11px] font-semibold text-amber-900 shadow-sm transition hover:bg-white active:scale-[0.98] sm:flex-none dark:border-amber-700/70 dark:bg-amber-900/50 dark:text-amber-100 dark:hover:bg-amber-900/80">
                        <flux:icon.arrows-right-left class="size-3.5" />
                        Ganti Akun
                    </button>
                @endif

                <form method="POST" action="{{ route('impersonate.leave') }}" class="flex-1 sm:flex-none">
                    @csrf
                    <button type="submit"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-600 to-orange-600 px-3.5 py-1.5 text-[11px] font-semibold text-white shadow-sm shadow-amber-600/25 transition hover:from-amber-700 hover:to-orange-700 active:scale-[0.98] dark:from-amber-500 dark:to-orange-500 dark:text-amber-950 dark:hover:from-amber-400 dark:hover:to-orange-400">
                        <flux:icon.arrow-uturn-left class="size-3.5" />
                        Kembali ke Admin
                    </button>
                </form>
            </div>
        </div>
    </div>
@endif