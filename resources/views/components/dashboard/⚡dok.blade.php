<?php

use App\Services\DashboardService;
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

    public string $serviceTypeFilter = '';

    #[Computed]
    public function areas(): array
    {
        return (new DashboardService())->areaOptions();
    }

    #[Computed]
    public function serviceTypes(): array
    {
        return (new DashboardService())->serviceTypeOptions();
    }

    #[Computed]
    public function data(): array
    {
        $service = new DashboardService();
        $period = $service->resolvePeriod($this->preset, $this->startDate, $this->endDate);

        return $service->dokSummary(
            period: $period,
            areaId: $this->areaFilter !== '' ? (int) $this->areaFilter : null,
            serviceTypeId: $this->serviceTypeFilter !== '' ? (int) $this->serviceTypeFilter : null,
        );
    }
};
?>

@php
    $d = $this->data;
    $anamnesiaKey = md5(json_encode($d['anamnesia_chart']));
    $areaKey = md5(json_encode($d['area_chart']));
    $serviceKey = md5(json_encode($d['service_chart']));
    $servicePieKey = md5(json_encode($d['service_doughnut']));
@endphp

<div class="space-y-5">
    {{-- Filter Lokal DOK + Info Logika Deduplikasi --}}
    <div class="flex flex-col gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/60 p-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-emerald-900/50 dark:bg-emerald-950/20">
        <p class="text-[11.5px] leading-relaxed text-emerald-900 dark:text-emerald-200">
            <strong>Perhitungan Santri Unik:</strong> Pada grafik anamnesia, area, dan tipe pelayanan, satu santri hanya dihitung <strong>1 kali per penyakit/kategori</strong> (pada kejadian pertama dalam rentang terpilih) meski mengalami keluhan yang sama berulang kali. Angka <em>kunjungan</em> tetap ditampilkan sebagai pembanding.
        </p>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <div class="w-40">
                <flux:select wire:model.live="areaFilter" size="sm">
                    <flux:select.option value="">Semua Area</flux:select.option>
                    @foreach ($this->areas as $area)
                        <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="w-44">
                <flux:select wire:model.live="serviceTypeFilter" size="sm">
                    <flux:select.option value="">Semua Tipe Layanan</flux:select.option>
                    @foreach ($this->serviceTypes as $st)
                        <flux:select.option value="{{ $st->id }}">{{ $st->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>
    </div>

    {{-- 1. JUMLAH PERIZINAN SAKIT BERDASARKAN STATUS --}}
    <section class="space-y-2.5">
        <div class="flex items-center gap-2">
            <flux:icon.clipboard-document-check class="size-4 text-emerald-600 dark:text-emerald-400" />
            <h2 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                Jumlah Perizinan Sakit Berdasarkan Status
            </h2>
            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Izin Sakit</div>
                <div class="mt-1 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($d['total_sick_permissions']) }}</div>
                <div class="mt-1 text-[10.5px] text-emerald-600 dark:text-emerald-400 font-medium">
                    {{ number_format($d['unique_sick_santris']) }} santri unik
                </div>
            </div>

            @forelse ($d['status_breakdown'] as $row)
                <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <flux:badge size="sm" :color="$row['color']">{{ $row['label'] }}</flux:badge>
                    <div class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($row['count']) }}</div>
                    <div class="mt-0.5 text-[10.5px] text-slate-400">perizinan</div>
                </div>
            @empty
                <div class="col-span-full sm:col-span-2 lg:col-span-5 flex items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-4 text-xs text-slate-400 dark:border-slate-700 dark:bg-slate-900">
                    Belum ada perizinan sakit pada periode ini.
                </div>
            @endforelse
        </div>
    </section>

    {{-- 2. FLUKTUASI BERDASARKAN ANAMNESIA & BERDASARKAN AREA --}}
    <section class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        {{-- Fluktuasi Anamnesia --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Fluktuasi Berdasarkan Anamnesia</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Top 5 anamnesia · menghitung santri unik (1 santri = 1 penyakit).</p>
            </div>

            @if (empty($d['anamnesia_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data anamnesia pada periode ini.</p>
            @else
                <div class="relative h-64" wire:key="dok-anamnesia-{{ $anamnesiaKey }}" x-data='dashboardChart(@json($d["anamnesia_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>

                <div class="mt-4 max-h-56 overflow-auto rounded-xl border border-slate-200/80 dark:border-slate-800">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/80 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Anamnesia</th>
                                <th class="px-3 py-2 text-right font-semibold">Santri Unik</th>
                                <th class="px-3 py-2 text-right font-semibold">Total Kasus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($d['anamnesia_breakdown'] as $row)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-200">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2 text-right font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($row['unique_santris']) }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-slate-400">{{ number_format($row['total_cases']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Fluktuasi Area --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Fluktuasi Berdasarkan Area</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Top 5 area asrama · menghitung santri unik per area.</p>
            </div>

            @if (empty($d['area_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data area pada periode ini.</p>
            @else
                <div class="relative h-64" wire:key="dok-area-{{ $areaKey }}" x-data='dashboardChart(@json($d["area_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>

                <div class="mt-4 max-h-56 overflow-auto rounded-xl border border-slate-200/80 dark:border-slate-800">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/80 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Asrama / Area</th>
                                <th class="px-3 py-2 text-right font-semibold">Santri Unik</th>
                                <th class="px-3 py-2 text-right font-semibold">Total Kasus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($d['area_breakdown'] as $row)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-200">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2 text-right font-bold tabular-nums text-sky-600 dark:text-sky-400">{{ number_format($row['unique_santris']) }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-slate-400">{{ number_format($row['total_cases']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    {{-- 3. FLUKTUASI BERDASARKAN TIPE PELAYANAN --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Fluktuasi Berdasarkan Tipe Pelayanan</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Distribusi dan tren layanan kesehatan berdasarkan santri unik per tipe pelayanan.</p>
        </div>

        @if (empty($d['service_breakdown']))
            <p class="py-12 text-center text-xs text-slate-400">Belum ada data tipe pelayanan pada periode ini.</p>
        @else
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <div class="relative h-64 lg:col-span-8" wire:key="dok-service-{{ $serviceKey }}" x-data='dashboardChart(@json($d["service_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>

                <div class="lg:col-span-4 flex flex-col justify-between gap-3">
                    <div class="relative h-44" wire:key="dok-service-pie-{{ $servicePieKey }}" x-data='dashboardChart(@json($d["service_doughnut"]))'>
                        <canvas x-ref="canvas"></canvas>
                    </div>

                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200/80 dark:divide-slate-800 dark:border-slate-800">
                        @foreach ($d['service_breakdown'] as $row)
                            <div class="flex items-center justify-between px-3 py-2 text-xs">
                                <span class="truncate font-medium text-slate-700 dark:text-slate-200">{{ $row['name'] }}</span>
                                <span class="shrink-0 tabular-nums">
                                    <strong class="text-teal-600 dark:text-teal-400">{{ number_format($row['unique_santris']) }}</strong>
                                    <span class="text-[10px] text-slate-400">santri ({{ number_format($row['total_cases']) }} kasus)</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </section>
</div>