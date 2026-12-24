<?php

use App\Services\DashboardService;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Reactive;
use Livewire\Component;

new class extends Component {
    #[Reactive]
    public string $preset = '30d';

    #[Reactive]
    public ?string $startDate = null;

    #[Reactive]
    public ?string $endDate = null;

    public string $institutionFilter = '';

    public string $areaFilter = '';

    #[Computed]
    public function institutions(): array
    {
        return (new DashboardService())->institutionOptions();
    }

    #[Computed]
    public function areas(): array
    {
        return (new DashboardService())->areaOptions();
    }

    #[Computed]
    public function data(): array
    {
        $service = new DashboardService();
        $period = $service->resolvePeriod($this->preset, $this->startDate, $this->endDate);

        return $service->bkSummary(
            period: $period,
            institutionId: $this->institutionFilter !== '' ? (int) $this->institutionFilter : null,
            areaId: $this->areaFilter !== '' ? (int) $this->areaFilter : null,
        );
    }

    public function newPermissionsUrl(): string
    {
        return Route::has('permissions.index')
            ? route('permissions.index', ['sort' => 'latest'])
            : '#';
    }
};
?>

@php
    $d = $this->data;
    $kpi = $d['kpi'];
    $trendKey = md5(json_encode($d['trend_chart']));
    $instKey = md5(json_encode($d['institution_chart']));
    $areaKey = md5(json_encode($d['area_chart']));
@endphp

<div class="space-y-5">
    {{-- Filter Lokal Lembaga & Area --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-slate-500 dark:text-slate-400">
            Saring statistik dan daftar perizinan berdasarkan lembaga formal atau asrama.
        </p>
        <div class="flex flex-wrap items-center gap-2">
            <div class="w-48">
                <flux:select wire:model.live="institutionFilter" size="sm">
                    <flux:select.option value="">Semua Lembaga Formal</flux:select.option>
                    @foreach ($this->institutions as $inst)
                        <flux:select.option value="{{ $inst->id }}">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="w-44">
                <flux:select wire:model.live="areaFilter" size="sm">
                    <flux:select.option value="">Semua Area</flux:select.option>
                    @foreach ($this->areas as $area)
                        <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>
    </div>

    {{-- KPI: Hari Ini, Keseluruhan, & Surat Tercetak --}}
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-sky-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-600 dark:text-sky-400">Perizinan Hari Ini</span>
                <flux:icon.sparkles class="size-4 text-sky-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['today_created']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">
                Pengajuan masuk hari ini · {{ number_format($kpi['today_starting']) }} mulai berlaku hari ini
            </div>
        </div>

        <div class="rounded-2xl border border-indigo-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Total Perizinan</span>
                <flux:icon.document-text class="size-4 text-indigo-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['total_all_time']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">
                Keseluruhan · {{ number_format($kpi['total_in_period']) }} pada periode terpilih
            </div>
        </div>

        <div class="rounded-2xl border border-emerald-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Surat Sudah Dicetak</span>
                <flux:icon.printer class="size-4 text-emerald-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['printed_unique']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">
                {{ number_format($kpi['total_prints']) }}x total cetak · {{ number_format($kpi['unprinted_letters']) }} belum dicetak
            </div>
        </div>
    </section>

    {{-- Tren Waktu Perizinan --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Fluktuasi Perizinan</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Perbandingan tren izin sakit dan izin keperluan sesuai periode terpilih.</p>
        </div>
        <div class="relative h-64" wire:key="bk-trend-{{ $trendKey }}" x-data='dashboardChart(@json($d["trend_chart"]))'>
            <canvas x-ref="canvas"></canvas>
        </div>
    </section>

    {{-- Fluktuasi Berdasarkan Lembaga Formal & Area --}}
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Berdasarkan Lembaga Formal</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Distribusi perizinan pada masing-masing lembaga pendidikan.</p>
            </div>
            @if (empty($d['institution_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data lembaga pada periode ini.</p>
            @else
                <div class="relative h-64" wire:key="bk-inst-{{ $instKey }}" x-data='dashboardChart(@json($d["institution_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Berdasarkan Area / Asrama</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Distribusi perizinan per asrama/rayon.</p>
            </div>
            @if (empty($d['area_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data area pada periode ini.</p>
            @else
                <div class="relative h-64" wire:key="bk-area-{{ $areaKey }}" x-data='dashboardChart(@json($d["area_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </div>
    </section>

    {{-- Sebaran Kamar + Akses Cepat Perizinan Baru --}}
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-12">
        {{-- Tabel Sebaran Kamar --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900 xl:col-span-5">
            <div class="border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Berdasarkan Area &amp; Kamar</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Top 15 kamar dengan frekuensi perizinan tertinggi.</p>
            </div>
            <div class="max-h-96 overflow-auto">
                <table class="w-full text-left text-xs">
                    <thead class="sticky top-0 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/80 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Area / Kamar</th>
                            <th class="px-4 py-2 text-right font-semibold">Izin</th>
                            <th class="px-4 py-2 text-right font-semibold">Santri</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($d['room_breakdown'] as $row)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-slate-800 dark:text-slate-200">
                                    {{ $row['area_name'] }}
                                    <span class="text-slate-400">· Kmr {{ $row['room_number'] }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-bold tabular-nums text-sky-600 dark:text-sky-400">{{ number_format($row['total_permissions']) }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums text-slate-500 dark:text-slate-400">{{ number_format($row['unique_santris']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-10 text-center text-xs text-slate-400">Belum ada data kamar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Akses Cepat Perizinan Baru --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900 xl:col-span-7">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Akses Cepat — Perizinan Baru</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">10 pengajuan perizinan terbaru yang masuk ke sistem.</p>
                </div>
                <div class="flex items-center gap-2">
                    @if (Route::has('permissions.create'))
                        <flux:button size="xs" variant="primary" :href="route('permissions.create')" icon="plus"
                            class="bg-indigo-600! hover:bg-indigo-700! text-white!">
                            Buat Izin
                        </flux:button>
                    @endif
                    <flux:button size="xs" variant="outline" :href="$this->newPermissionsUrl()" icon-trailing="arrow-right">
                        Semua Izin
                    </flux:button>
                </div>
            </div>

            <div class="max-h-96 overflow-auto">
                <table class="w-full text-left text-xs">
                    <thead class="sticky top-0 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/80 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Santri</th>
                            <th class="px-4 py-2 font-semibold">Lembaga / Area</th>
                            <th class="px-4 py-2 font-semibold">Jenis</th>
                            <th class="px-4 py-2 font-semibold">Status</th>
                            <th class="px-4 py-2 text-right font-semibold">Masuk</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($d['recent_permissions'] as $perm)
                            @php
                                $rawStatus = is_object($perm->regulation_status) ? $perm->regulation_status->value : (string) $perm->regulation_status;
                                $meta = (new DashboardService())->statusMeta($rawStatus);
                            @endphp
                            <tr wire:key="bk-recent-{{ $perm->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="px-4 py-2.5">
                                    <div class="font-semibold text-slate-900 dark:text-white">{{ $perm->santri?->name ?? '—' }}</div>
                                    <div class="font-mono text-[10px] text-slate-400">{{ $perm->santri?->nis ?? '—' }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-slate-600 dark:text-slate-300">
                                    <div>{{ $perm->santri?->formalInstitutionClass?->formalInstitution?->name ?? '—' }}</div>
                                    <div class="text-[10px] text-slate-400">
                                        {{ $perm->santri?->area?->name ?? '—' }}@if ($perm->santri?->room_number) · Kmr {{ $perm->santri->room_number }}@endif
                                    </div>
                                </td>
                                <td class="px-4 py-2.5">
                                    <flux:badge size="sm" :color="$perm->is_sick ? 'emerald' : 'sky'">
                                        {{ $perm->is_sick ? 'Sakit' : ($perm->permissionType?->name ?? 'Keperluan') }}
                                    </flux:badge>
                                </td>
                                <td class="px-4 py-2.5">
                                    <flux:badge size="sm" :color="$meta['color']">{{ $meta['label'] }}</flux:badge>
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums text-[10.5px] text-slate-500 dark:text-slate-400">
                                    {{ $perm->created_at?->diffForHumans() ?? '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">
                                    Belum ada perizinan terbaru.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>