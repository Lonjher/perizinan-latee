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

    public string $areaFilter = '';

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

        return $service->kamtibSummary(
            period: $period,
            areaId: $this->areaFilter !== '' ? (int) $this->areaFilter : null,
        );
    }

    public function unverifiedUrl(): string
    {
        return Route::has('permissions.index')
            ? route('permissions.index', ['status' => 'menunggu_verifikasi_kamtib'])
            : '#';
    }
};
?>

@php
    $d = $this->data;
    $kpi = $d['kpi'];
    $trendKey = md5(json_encode($d['trend_chart']));
    $areaKey = md5(json_encode($d['area_chart']));
    $roomKey = md5(json_encode($d['room_chart']));
@endphp

<div class="space-y-5">
    {{-- Filter Lokal Area --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-slate-500 dark:text-slate-400">
            Filter asrama/area untuk memfokuskan analisis per kamar.
        </p>
        <div class="w-48">
            <flux:select wire:model.live="areaFilter" size="sm">
                <flux:select.option value="">Semua Asrama / Area</flux:select.option>
                @foreach ($this->areas as $area)
                    <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    {{-- KPI: Perizinan, Pelanggaran, Perpanjangan, & Antrean Verifikasi --}}
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-2xl border border-sky-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-sky-600 dark:text-sky-400">Perizinan</span>
                <flux:icon.document-text class="size-4 text-sky-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['total_permissions']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">Dalam periode terpilih</div>
        </div>

        <div class="rounded-2xl border border-rose-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-rose-600 dark:text-rose-400">Pelanggaran</span>
                <flux:icon.exclamation-triangle class="size-4 text-rose-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['total_violations']) }}</div>
            <div class="mt-1 text-[10.5px] text-rose-600 dark:text-rose-400">
                {{ $kpi['unverified_violations'] }} belum diverifikasi · {{ $kpi['exempted_violations'] }} dispensasi
            </div>
        </div>

        <div class="rounded-2xl border border-amber-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">Perpanjangan</span>
                <flux:icon.arrow-path class="size-4 text-amber-500" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['total_extensions']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">{{ $kpi['late_extensions'] }} terlambat diperpanjang</div>
        </div>

        <div class="rounded-2xl border border-amber-300 bg-amber-50/80 p-4 shadow-sm dark:border-amber-800/70 dark:bg-amber-950/30">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-semibold uppercase tracking-wider text-amber-800 dark:text-amber-300">Belum Diverifikasi</span>
                <flux:icon.clock class="size-4 text-amber-600 dark:text-amber-400" />
            </div>
            <div class="mt-2 text-2xl font-extrabold tabular-nums text-amber-900 dark:text-amber-200">{{ number_format($kpi['pending_verifications']) }}</div>
            <a href="{{ $this->unverifiedUrl() }}" class="mt-1 inline-flex items-center gap-1 text-[10.5px] font-semibold text-amber-700 hover:underline dark:text-amber-300">
                Buka antrean verifikasi
                <flux:icon.arrow-right class="size-3" />
            </a>
        </div>
    </section>

    {{-- Tren Waktu --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tren Perizinan, Pelanggaran &amp; Perpanjangan</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Fluktuasi harian/mingguan/bulanan mengikuti periode terpilih.</p>
        </div>
        <div class="relative h-64" wire:key="kamtib-trend-{{ $trendKey }}" x-data='dashboardChart(@json($d["trend_chart"]))'>
            <canvas x-ref="canvas"></canvas>
        </div>
    </section>

    {{-- Fluktuasi Berdasarkan Area & Kamar --}}
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Perizinan &amp; Pelanggaran per Area</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Perbandingan volume izin dan pelanggaran tiap asrama.</p>
            </div>
            @if (empty($d['area_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data pada periode ini.</p>
            @else
                <div class="relative h-72" wire:key="kamtib-area-{{ $areaKey }}" x-data='dashboardChart(@json($d["area_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Sebaran per Kamar (Top 10)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Diurutkan berdasarkan beban pelanggaran &amp; perizinan.</p>
            </div>
            @if (empty($d['room_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data kamar pada periode ini.</p>
            @else
                <div class="relative h-72" wire:key="kamtib-room-{{ $roomKey }}" x-data='dashboardChart(@json($d["room_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>
            @endif
        </div>
    </section>

    {{-- Akses Cepat Verifikasi Perizinan --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3.5 sm:px-5 dark:border-slate-800">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Akses Cepat — Menunggu Verifikasi KAMTIB</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Menampilkan hingga 10 pengajuan terlama yang belum diverifikasi.</p>
            </div>
            <flux:button size="sm" variant="primary" :href="$this->unverifiedUrl()" icon-trailing="arrow-right"
                class="bg-amber-600! hover:bg-amber-700! text-white!">
                Lihat Semua ({{ $kpi['pending_verifications'] }})
            </flux:button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-2.5 font-semibold">Santri</th>
                        <th class="px-4 py-2.5 font-semibold">Asrama / Kamar</th>
                        <th class="px-4 py-2.5 font-semibold">Jenis Izin</th>
                        <th class="px-4 py-2.5 font-semibold">Periode</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($d['pending_verifications'] as $perm)
                        <tr wire:key="kamtib-pending-{{ $perm->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $perm->santri?->name ?? '—' }}</div>
                                <div class="font-mono text-[10px] text-slate-500 dark:text-slate-400">{{ $perm->santri?->nis ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $perm->santri?->area?->name ?? '—' }}
                                @if ($perm->santri?->room_number)
                                    <span class="text-slate-400">· Kmr {{ $perm->santri->room_number }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$perm->is_sick ? 'emerald' : 'sky'">
                                    {{ $perm->is_sick ? 'Sakit' : ($perm->permissionType?->name ?? 'Keperluan') }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 tabular-nums text-slate-600 dark:text-slate-300">
                                {{ $perm->start_date?->format('d/m/Y') ?? '—' }}
                                –
                                {{ ($perm->effective_end_date ?? $perm->last_date)?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button size="xs" variant="outline"
                                    :href="Route::has('permissions.show') ? route('permissions.show', $perm->id) : $this->unverifiedUrl()">
                                    Verifikasi
                                </flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">
                                Tidak ada perizinan yang menunggu verifikasi saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>