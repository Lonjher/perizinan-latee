<?php

use App\Models\User;
use App\Services\ImpersonationService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new class extends Component {
    public bool $show = false;

    public string $search = '';

    public string $roleFilter = '';

    #[On('open-switch-account')]
    public function open(): void
    {
        if (! (new ImpersonationService())->canUseSwitcher()) {
            return;
        }

        $this->reset(['search', 'roleFilter']);
        $this->show = true;
    }

    public function close(): void
    {
        $this->show = false;
    }

    #[Computed]
    public function roles(): Collection
    {
        return Role::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->reject(fn (Role $role) => in_array(strtolower(trim($role->name)), ['admin', 'super admin', 'super-admin'], true))
            ->values();
    }

    #[Computed]
    public function users(): Collection
    {
        $service = new ImpersonationService();
        $actor = $service->realActor();

        if (! $actor || ! $service->canUseSwitcher()) {
            return new Collection();
        }

        return User::query()
            ->with('roles:id,name')
            ->where('id', '!=', $actor->id)
            ->when($this->roleFilter !== '', function ($query): void {
                $query->whereHas('roles', fn ($q) => $q->where('name', $this->roleFilter));
            })
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%' . trim($this->search) . '%';
                $query->where(function ($sub) use ($term): void {
                    $sub->where('full_name', 'like', $term)
                        ->orWhere('username', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('full_name')
            ->limit(30)
            ->get();
    }
};
?>

@php
    $service = new \App\Services\ImpersonationService();
    $actor = $service->realActor();
    $isImpersonating = $service->isImpersonating();
    $currentUserId = auth()->id();
@endphp

<flux:modal wire:model="show"
    class="w-full max-w-lg p-0! overflow-hidden rounded-3xl border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-900">

    {{-- HEADER --}}
    <div class="shrink-0 bg-gradient-to-r from-brand-700 to-teal-600 px-5 py-4 text-white">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/20 ring-1 ring-white/25">
                    <flux:icon.arrows-right-left class="size-4 text-white" />
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold leading-tight">Switch Akun</h3>
                    <p class="mt-0.5 text-[11px] text-white/85">
                        Masuk sementara sebagai petugas lain untuk pengecekan akses &amp; tampilan.
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- BODY --}}
    <div class="space-y-3 p-5 text-xs">
        {{-- Pencarian & Filter Role --}}
        <div class="flex flex-col gap-2 sm:flex-row">
            <div class="flex-1">
                <flux:input wire:model.live.debounce.250ms="search" size="sm" icon="magnifying-glass"
                    placeholder="Cari nama, username, atau email..." />
            </div>
            <div class="w-full sm:w-36">
                <flux:select wire:model.live="roleFilter" size="sm">
                    <flux:select.option value="">Semua Role</flux:select.option>
                    @foreach ($this->roles as $role)
                        <flux:select.option value="{{ $role->name }}">{{ strtoupper($role->name) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        {{-- Daftar Akun --}}
        <div class="max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-2xl border border-slate-200/80 dark:divide-zinc-800 dark:border-zinc-700">
            @forelse ($this->users as $target)
                @php
                    $displayName = $target->full_name ?: ($target->username ?: $target->email);
                    $initials = collect(explode(' ', trim($displayName)))
                        ->filter()
                        ->take(2)
                        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
                        ->implode('');
                    $isCurrent = $target->id === $currentUserId;
                    $canSwitch = $actor ? $service->canImpersonate($actor, $target) : false;
                @endphp

                <div wire:key="switch-user-{{ $target->id }}"
                    class="flex items-center justify-between gap-3 px-3.5 py-2.5 transition hover:bg-slate-50/80 dark:hover:bg-zinc-800/50">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[11px] font-bold text-slate-700 ring-1 ring-slate-200 dark:bg-zinc-800 dark:text-zinc-200 dark:ring-zinc-700">
                            {{ $initials ?: '?' }}
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="truncate font-semibold text-slate-900 dark:text-white">{{ $displayName }}</span>
                                @if ($isCurrent)
                                    <flux:badge size="sm" color="amber">Aktif</flux:badge>
                                @elseif (! $target->is_active)
                                    <flux:badge size="sm" color="zinc">Nonaktif</flux:badge>
                                @endif
                            </div>

                            <div class="mt-0.5 truncate text-[10.5px] text-slate-500 dark:text-zinc-400">
                                {{ $target->email }}
                                @if ($target->username)
                                    · {{ $target->username }}
                                @endif
                            </div>

                            @if ($target->roles->isNotEmpty())
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($target->roles as $role)
                                        @php
                                            $roleColor = match (strtolower($role->name)) {
                                                'dok' => 'emerald',
                                                'kamtib' => 'amber',
                                                'bk' => 'indigo',
                                                'admin', 'super admin', 'super-admin' => 'sky',
                                                default => 'zinc',
                                            };
                                        @endphp
                                        <flux:badge size="sm" :color="$roleColor">{{ strtoupper($role->name) }}</flux:badge>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="shrink-0">
                        @if ($isCurrent)
                            <span class="px-2.5 py-1 text-[10.5px] font-medium text-amber-700 dark:text-amber-300">
                                Digunakan
                            </span>
                        @elseif ($canSwitch)
                            <form method="POST" action="{{ route('impersonate.start', $target) }}">
                                @csrf
                                <button type="submit"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-brand-700 px-3 py-1.5 text-[11px] font-semibold text-white transition hover:bg-brand-800 dark:bg-brand-400 dark:text-brand-950 dark:hover:bg-brand-300">
                                    Masuk
                                    <flux:icon.arrow-right class="size-3" />
                                </button>
                            </form>
                        @else
                            <span class="px-2 py-1 text-[10.5px] text-slate-400 dark:text-zinc-500">
                                Dikunci
                            </span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-xs text-slate-400 dark:text-zinc-500">
                    Tidak ada akun yang sesuai filter.
                </div>
            @endforelse
        </div>

        <p class="text-[10.5px] leading-relaxed text-slate-500 dark:text-zinc-400">
            Menampilkan maksimal 30 akun. Akun admin lain dan akun nonaktif dikunci dari perpindahan langsung; setiap perpindahan dicatat di log aplikasi.
        </p>
    </div>

    {{-- FOOTER --}}
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50/70 px-5 py-3 dark:border-zinc-700 dark:bg-zinc-900/60">
        @if ($isImpersonating)
            <form method="POST" action="{{ route('impersonate.leave') }}">
                @csrf
                <button type="submit"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-amber-600 px-3.5 py-1.5 text-[11.5px] font-semibold text-white transition hover:bg-amber-700">
                    <flux:icon.arrow-uturn-left class="size-3.5" />
                    Kembali ke Akun Admin
                </button>
            </form>
        @else
            <span></span>
        @endif

        <button type="button" wire:click="close"
            class="cursor-pointer rounded-full border border-slate-300 bg-white px-4 py-1.5 text-[11.5px] font-medium text-slate-700 transition hover:bg-slate-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700">
            Tutup
        </button>
    </div>
</flux:modal>