<?php

use App\Services\DashboardService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    public string $preset = '30d';

    public ?string $startDate = null;

    public ?string $endDate = null;

    public string $activeTab = 'admin';

    public function mount(): void
    {
        $role = $this->userRole;
        abort_if($role === null, 403, 'Akun Anda belum memiliki role yang diizinkan mengakses dashboard.');

        $this->activeTab = $role;
        $this->startDate = now()->subDays(29)->toDateString();
        $this->endDate = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        if ($this->userRole !== 'admin') {
            return;
        }

        if (in_array($tab, ['admin', 'dok', 'kamtib', 'bk'], true)) {
            $this->activeTab = $tab;
        }
    }

    #[Computed]
    public function userRole(): ?string
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        $roles = $user->getRoleNames()
            ->map(fn (string $r) => strtolower(trim($r)))
            ->all();

        return match (true) {
            in_array('admin', $roles, true) || in_array('super admin', $roles, true) || in_array('super-admin', $roles, true) => 'admin',
            in_array('dok', $roles, true) => 'dok',
            in_array('kamtib', $roles, true) => 'kamtib',
            in_array('bk', $roles, true) => 'bk',
            default => null,
        };
    }

    #[Computed]
    public function periodLabel(): string
    {
        return (new DashboardService())->resolvePeriod($this->preset, $this->startDate, $this->endDate)['label'];
    }
};
?>

@php
    $role = $this->userRole;
    $displayView = $role === 'admin' ? $activeTab : $role;

    $roleMeta = match ($displayView) {
        'dok' => [
            'badge' => 'Divisi Kesehatan (DOK)',
            'title' => 'Dashboard Kesehatan',
            'desc' => 'Pantau status izin sakit dan fluktuasi santri sakit unik berdasarkan anamnesia, area, dan tipe pelayanan.',
            'iconBg' => 'from-emerald-500 to-teal-600 shadow-emerald-500/20',
            'orb' => 'bg-emerald-400/15 dark:bg-emerald-500/10',
            'eyebrow' => 'text-emerald-600 dark:text-emerald-400',
        ],
        'kamtib' => [
            'badge' => 'Keamanan & Ketertiban (KAMTIB)',
            'title' => 'Dashboard KAMTIB',
            'desc' => 'Rekap perizinan, pelanggaran, perpanjangan, sebaran area/kamar, dan antrean verifikasi.',
            'iconBg' => 'from-amber-500 to-orange-600 shadow-amber-500/20',
            'orb' => 'bg-amber-400/15 dark:bg-amber-500/10',
            'eyebrow' => 'text-amber-600 dark:text-amber-400',
        ],
        'bk' => [
            'badge' => 'Bimbingan & Konseling (BK)',
            'title' => 'Dashboard BK',
            'desc' => 'Statistik perizinan hari ini, keseluruhan, surat tercetak, dan sebaran lembaga, area, serta kamar.',
            'iconBg' => 'from-indigo-500 to-sky-600 shadow-indigo-500/20',
            'orb' => 'bg-indigo-400/15 dark:bg-indigo-500/10',
            'eyebrow' => 'text-indigo-600 dark:text-indigo-400',
        ],
        default => [
            'badge' => 'Administrator',
            'title' => 'Laporan Eksekutif Perizinan',
            'desc' => 'Ringkasan menyeluruh data master, perizinan sakit, kepatuhan KAMTIB, dan layanan BK PP Annuqayah Latee.',
            'iconBg' => 'from-sky-500 to-brand-600 shadow-sky-500/20',
            'orb' => 'bg-sky-400/15 dark:bg-sky-500/10',
            'eyebrow' => 'text-sky-600 dark:text-sky-400',
        ],
    };
@endphp

<div class="space-y-5">
    {{-- ══════════ HEADER & FILTER PERIODE ══════════ --}}
    <header class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true" class="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full blur-2xl {{ $roleMeta['orb'] }}"></div>

        <div class="relative z-10 flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br text-white shadow-md {{ $roleMeta['iconBg'] }}">
                    @if ($displayView === 'dok')
                        <flux:icon.heart class="size-5" />
                    @elseif ($displayView === 'kamtib')
                        <flux:icon.shield-check class="size-5" />
                    @elseif ($displayView === 'bk')
                        <flux:icon.academic-cap class="size-5" />
                    @else
                        <flux:icon.squares-2x2 class="size-5" />
                    @endif
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] {{ $roleMeta['eyebrow'] }}">
                            {{ $roleMeta['badge'] }}
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <flux:icon.calendar class="size-3" />
                            {{ $this->periodLabel }}
                        </span>
                    </div>

                    <h1 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        {{ $roleMeta['title'] }}
                    </h1>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Halo, <span class="font-semibold text-slate-700 dark:text-slate-200">{{ auth()->user()?->full_name ?? auth()->user()?->name }}</span> — {{ $roleMeta['desc'] }}
                    </p>
                </div>
            </div>

            {{-- Filter Periode Global --}}
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="w-40">
                    <flux:select wire:model.live="preset" size="sm">
                        <flux:select.option value="7d">7 Hari Terakhir</flux:select.option>
                        <flux:select.option value="30d">30 Hari Terakhir</flux:select.option>
                        <flux:select.option value="90d">90 Hari Terakhir</flux:select.option>
                        <flux:select.option value="month">Bulan Ini</flux:select.option>
                        <flux:select.option value="year">Tahun Ini</flux:select.option>
                        <flux:select.option value="all">Semua Waktu</flux:select.option>
                        <flux:select.option value="custom">Rentang Kustom</flux:select.option>
                    </flux:select>
                </div>

                @if ($preset === 'custom')
                    <input type="date" wire:model.live="startDate"
                        class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                    <span class="text-xs text-slate-400">s.d.</span>
                    <input type="date" wire:model.live="endDate"
                        class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                @endif
            </div>
        </div>

        {{-- Tab Switcher Khusus Admin --}}
        @if ($role === 'admin')
            <nav class="relative z-10 mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-3 dark:border-slate-800">
                @foreach ([
                    'admin' => ['label' => 'Semua Laporan', 'icon' => 'squares-2x2'],
                    'dok' => ['label' => 'DOK (Kesehatan)', 'icon' => 'heart'],
                    'kamtib' => ['label' => 'KAMTIB', 'icon' => 'shield-check'],
                    'bk' => ['label' => 'BK', 'icon' => 'academic-cap'],
                ] as $tabKey => $tab)
                    <button type="button" wire:click="setTab('{{ $tabKey }}')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-semibold transition
                            {{ $activeTab === $tabKey
                                ? 'bg-brand-700 text-white shadow-sm dark:bg-brand-400 dark:text-brand-950'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700' }}">
                        <flux:icon :name="$tab['icon']" class="size-3.5" />
                        {{ $tab['label'] }}
                    </button>
                @endforeach
            </nav>
        @endif
    </header>

    {{-- ══════════ ISI DASHBOARD SESUAI ROLE / TAB ══════════ --}}
    @if ($displayView === 'admin')
        <livewire:dashboard.admin
            :preset="$preset"
            :start-date="$startDate"
            :end-date="$endDate"
            wire:key="dashboard-view-admin" />
    @elseif ($displayView === 'dok')
        <livewire:dashboard.dok
            :preset="$preset"
            :start-date="$startDate"
            :end-date="$endDate"
            wire:key="dashboard-view-dok" />
    @elseif ($displayView === 'kamtib')
        <livewire:dashboard.kamtib
            :preset="$preset"
            :start-date="$startDate"
            :end-date="$endDate"
            wire:key="dashboard-view-kamtib" />
    @elseif ($displayView === 'bk')
        <livewire:dashboard.bk
            :preset="$preset"
            :start-date="$startDate"
            :end-date="$endDate"
            wire:key="dashboard-view-bk" />
    @endif
</div>