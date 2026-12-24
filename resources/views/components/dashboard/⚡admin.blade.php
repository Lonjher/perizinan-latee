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

    #[Computed]
    public function data(): array
    {
        $service = new DashboardService();
        $period = $service->resolvePeriod($this->preset, $this->startDate, $this->endDate);

        return $service->adminSummary($period);
    }
};
?>

@php
    $d = $this->data;
    $kpi = $d['kpi'];
    $master = $d['master'];
    $combinedKey = md5(json_encode($d['combined_chart']));
    $statusKey = md5(json_encode($d['status_chart']));
@endphp

<div class="space-y-5">
    {{-- KPI Utama Lintas Divisi --}}
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Perizinan</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ number_format($kpi['total_permissions']) }}</div>
            <div class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">
                {{ $kpi['sick_total'] }} sakit · {{ $kpi['non_sick_total'] }} keperluan
            </div>
        </div>

        <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/50 p-4 shadow-sm dark:border-emerald-900/50 dark:bg-emerald-950/20">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Santri Sakit Unik</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-emerald-700 dark:text-emerald-300">{{ number_format($kpi['unique_sick_santris']) }}</div>
            <div class="mt-1 text-[10.5px] text-emerald-700/80 dark:text-emerald-400/80">Dari {{ $kpi['sick_total'] }} izin sakit</div>
        </div>

        <div class="rounded-2xl border border-amber-200/80 bg-amber-50/50 p-4 shadow-sm dark:border-amber-900/50 dark:bg-amber-950/20">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-amber-700 dark:text-amber-400">Menunggu Verifikasi</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-amber-700 dark:text-amber-300">{{ number_format($kpi['pending_verification']) }}</div>
            <div class="mt-1 text-[10.5px] text-amber-700/80 dark:text-amber-400/80">Antrean KAMTIB aktif</div>
        </div>

        <div class="rounded-2xl border border-rose-200/80 bg-rose-50/50 p-4 shadow-sm dark:border-rose-900/50 dark:bg-rose-950/20">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-rose-700 dark:text-rose-400">Pelanggaran</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-rose-700 dark:text-rose-300">{{ number_format($kpi['total_violations']) }}</div>
            <div class="mt-1 text-[10.5px] text-rose-700/80 dark:text-rose-400/80">{{ $kpi['unverified_violations'] }} belum diverifikasi</div>
        </div>

        <div class="rounded-2xl border border-sky-200/80 bg-sky-50/50 p-4 shadow-sm dark:border-sky-900/50 dark:bg-sky-950/20">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-700 dark:text-sky-400">Perpanjangan</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-sky-700 dark:text-sky-300">{{ number_format($kpi['total_extensions']) }}</div>
            <div class="mt-1 text-[10.5px] text-sky-700/80 dark:text-sky-400/80">{{ $kpi['due_active'] }} izin jatuh tempo</div>
        </div>

        <div class="rounded-2xl border border-indigo-200/80 bg-indigo-50/50 p-4 shadow-sm dark:border-indigo-900/50 dark:bg-indigo-950/20">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">Surat Tercetak</div>
            <div class="mt-1.5 text-2xl font-extrabold tabular-nums text-indigo-700 dark:text-indigo-300">{{ number_format($kpi['printed_unique']) }}</div>
            <div class="mt-1 text-[10.5px] text-indigo-700/80 dark:text-indigo-400/80">{{ $kpi['total_prints'] }}x total cetak</div>
        </div>
    </section>

    {{-- Strip Data Master --}}
    <section class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([
            ['label' => 'Santri Aktif', 'value' => $master['active_santris'] . ' / ' . $master['total_santris']],
            ['label' => 'Asrama / Area', 'value' => $master['total_areas']],
            ['label' => 'Lembaga Formal', 'value' => $master['total_institutions']],
            ['label' => 'Kelas', 'value' => $master['total_classes']],
            ['label' => 'Petugas Aktif', 'value' => $master['active_users']],
            ['label' => 'Dispensasi Pelanggaran', 'value' => $kpi['exempted_violations']],
        ] as $item)
            <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-800/40">
                <span class="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">{{ $item['label'] }}</span>
                <span class="text-xs font-bold tabular-nums text-slate-800 dark:text-slate-100">{{ $item['value'] }}</span>
            </div>
        @endforeach
    </section>

    {{-- Grafik Gabungan + Distribusi Status --}}
    <section class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 lg:col-span-8">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Fluktuasi Aktivitas Gabungan</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Perbandingan tren izin sakit, izin keperluan, pelanggaran, dan perpanjangan.</p>
            </div>
            <div class="relative h-72" wire:key="admin-combined-{{ $combinedKey }}" x-data='dashboardChart(@json($d["combined_chart"]))'>
                <canvas x-ref="canvas"></canvas>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 lg:col-span-4">
            <div class="mb-3">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Status Perizinan</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Komposisi seluruh regulasi perizinan.</p>
            </div>
            @if (empty($d['status_breakdown']))
                <p class="py-16 text-center text-xs text-slate-400">Belum ada data pada periode ini.</p>
            @else
                <div class="relative h-52" wire:key="admin-status-{{ $statusKey }}" x-data='dashboardChart(@json($d["status_chart"]))'>
                    <canvas x-ref="canvas"></canvas>
                </div>
                <div class="mt-3 space-y-1.5 border-t border-slate-100 pt-3 dark:border-slate-800">
                    @foreach ($d['status_breakdown'] as $row)
                        <div class="flex items-center justify-between text-xs">
                            <flux:badge size="sm" :color="$row['color']">{{ $row['label'] }}</flux:badge>
                            <span class="font-bold tabular-nums text-slate-800 dark:text-slate-200">{{ number_format($row['count']) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- Ringkasan 3 Pilar (DOK / KAMTIB / BK) --}}
    <section class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Top Anamnesia Unik (DOK) --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center gap-2">
                <flux:icon.heart class="size-4 text-emerald-600 dark:text-emerald-400" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Top Anamnesia (DOK)</h3>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($d['top_anamnesias'] as $row)
                    <div class="flex items-center justify-between py-2 text-xs">
                        <span class="truncate font-medium text-slate-700 dark:text-slate-200">{{ $row['name'] }}</span>
                        <span class="shrink-0 tabular-nums">
                            <strong class="text-emerald-600 dark:text-emerald-400">{{ $row['unique_santris'] }}</strong>
                            <span class="text-[10px] text-slate-400">santri</span>
                        </span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Belum ada data sakit.</p>
                @endforelse
            </div>
        </div>

        {{-- Top Area Pelanggaran (KAMTIB) --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center gap-2">
                <flux:icon.shield-check class="size-4 text-rose-600 dark:text-rose-400" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Top Area Pelanggaran (KAMTIB)</h3>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($d['top_areas_violation'] as $row)
                    <div class="flex items-center justify-between py-2 text-xs">
                        <span class="truncate font-medium text-slate-700 dark:text-slate-200">{{ $row['name'] }}</span>
                        <span class="shrink-0 tabular-nums text-[11px]">
                            <strong class="text-rose-600 dark:text-rose-400">{{ $row['violations_count'] }}</strong>
                            <span class="text-slate-400">pelanggaran · {{ $row['permissions_count'] }} izin</span>
                        </span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Belum ada data pelanggaran.</p>
                @endforelse
            </div>
        </div>

        {{-- Top Lembaga Formal (BK) --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center gap-2">
                <flux:icon.academic-cap class="size-4 text-indigo-600 dark:text-indigo-400" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Top Lembaga Formal (BK)</h3>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($d['top_institutions'] as $row)
                    <div class="flex items-center justify-between py-2 text-xs">
                        <span class="truncate font-medium text-slate-700 dark:text-slate-200">{{ $row['name'] }}</span>
                        <span class="shrink-0 tabular-nums">
                            <strong class="text-indigo-600 dark:text-indigo-400">{{ $row['total_permissions'] }}</strong>
                            <span class="text-[10px] text-slate-400">izin ({{ $row['unique_santris'] }} santri)</span>
                        </span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Belum ada data perizinan.</p>
                @endforelse
            </div>
        </div>
    </section>
</div>