@php
    $user = auth()->user();
    $displayName = $user->full_name ?? $user->name;
    $avatarUrl = $user->avatar ? asset('storage/' . $user->avatar) : null;
    $roleLabels = $user->getRoleNames()->map(fn ($role) => ucfirst($role));
    $primaryRole = $roleLabels->first() ?? 'User';
@endphp

<flux:dropdown position="bottom" align="end">
    <button type="button"
        class="group inline-flex h-9 items-center gap-2 rounded-full cursor-pointer
               p-0 sm:p-1 sm:pe-3
               sm:border sm:border-slate-200/80 sm:bg-white/90 sm:shadow-sm sm:shadow-emerald-500/15
               transition-all duration-150
               sm:hover:border-sky-300 sm:hover:bg-slate-50
               dark:sm:border-slate-700/80 dark:sm:bg-slate-800/80 dark:sm:hover:border-sky-600/60 dark:sm:hover:bg-slate-800">
        <flux:avatar circle :name="$displayName" color="sky" :src="$avatarUrl" size="sm"
            class="size-9 sm:size-7 shrink-0 border-0 ring-0" />

        {{-- Nama & Role --}}
        <div class="hidden sm:block text-left leading-tight min-w-0">
            <div class="max-w-[90px] truncate text-[11px] font-semibold text-slate-900 dark:text-white">
                {{ $displayName }}
            </div>
            <div class="max-w-[90px] truncate text-[9px] font-medium text-sky-600 dark:text-sky-400">
                {{ __($primaryRole) }}
            </div>
        </div>

        {{-- Chevron --}}
        <svg class="hidden sm:block size-3 shrink-0 text-slate-400 dark:text-zinc-500 transition-transform duration-200 group-aria-expanded:rotate-180"
            xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
            stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="m6 9 6 6 6-6" />
        </svg>
    </button>

    <flux:menu class="w-52 rounded-xl">
        <div class="flex items-center gap-2.5 px-2 py-2">
            <flux:avatar circle :name="$displayName" color="sky" :src="$avatarUrl" size="xs"
                class="size-8 shrink-0 border-0 ring-0" />
            <div class="flex flex-col min-w-0 flex-1">
                <span class="truncate text-xs font-semibold text-slate-900 dark:text-zinc-100">
                    {{ $displayName }}
                </span>
                <span class="truncate text-[10px] font-semibold text-sky-600 dark:text-sky-400">
                    {{ $roleLabels->isNotEmpty() ? $roleLabels->join(', ') : '—' }}
                </span>
            </div>
        </div>

        <flux:menu.separator />

        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
            {{ __('Settings') }}
        </flux:menu.item>
        
        @if (app(\App\Services\ImpersonationService::class)->canUseSwitcher())
            <flux:menu.item icon="arrows-right-left" x-data
                x-on:click="$dispatch('open-switch-account')">
                Switch Akun
            </flux:menu.item>
        @endif

        <flux:menu.separator />

        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item as="button" type="submit" variant="danger" icon="arrow-right-start-on-rectangle"
                class="w-full cursor-pointer" data-test="logout-button">
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>