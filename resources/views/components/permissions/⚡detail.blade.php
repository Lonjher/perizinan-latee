<?php

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public ?int $permissionId = null;

    public string $rejection_excuse = '';

    public ?string $last_date = null;

    public function load(int $id): void
    {
        $this->resetErrorBag();
        $this->rejection_excuse = '';
        $this->permissionId = $id;
        unset($this->permission);
        unset($this->extensions);
        $this->last_date = $this->permission?->last_date?->toDateString();
    }

    #[On('extension-saved')]
    #[On('permission-saved')]
    public function refreshDetail(): void
    {
        unset($this->permission);
        unset($this->extensions);
    }

    #[Computed]
    public function permission(): ?SantriPermission
    {
        if (! $this->permissionId) {
            return null;
        }

        return SantriPermission::query()
            ->with([
                'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                'santri.area:id,name',
                'santri.formalInstitutionClass:id,name',
                'permissionType:id,name',
                'serviceType:id,name',
                'anamnesias:id,name',
                'violations' => fn ($q) => $q->whereNull('permission_extension_id')->orderByDesc('id'),
            ])
            ->find($this->permissionId);
    }

    #[Computed]
    public function extensions(): Collection
    {
        if (! $this->permissionId) {
            return new Collection();
        }

        return PermissionExtension::query()
            ->with([
                'violations' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->where('santri_permission_id', $this->permissionId)
            ->orderByDesc('renewal_cycle')
            ->get();
    }

    #[Computed]
    public function approvalDurationDays(): ?int
    {
        $start = $this->permission?->start_date;
        if (! $start || ! $this->last_date) {
            return null;
        }

        try {
            $end = Carbon::parse($this->last_date)->startOfDay();
            $diff = (int) $start->copy()->startOfDay()->diffInDays($end, false);

            return $diff >= 0 ? $diff + 1 : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function approve(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('verify', $permission);

        if ($permission->isFinished()) {
            Flux::toast(text: 'Perizinan ini sudah selesai dan tidak dapat disetujui lagi.', variant: 'warning');

            return;
        }

        $updatePayload = [
            'regulation_status' => RegulationStatus::AKTIF(),
            'rejection_excuse' => null,
        ];

        $minDate = $permission->start_date?->toDateString();
        $rules = ['required', 'date'];
        if ($minDate !== null) {
            $rules[] = 'after_or_equal:' . $minDate;
        }

        $this->validate([
            'last_date' => $rules,
        ], [
            'last_date.required' => 'Tanggal akhir/selesai wajib diisi sebelum menyetujui perizinan.',
            'last_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai.',
        ]);

        $updatePayload['last_date'] = $this->last_date;
        $updatePayload['effective_end_date'] = $this->last_date;

        $permission->update($updatePayload);

        Flux::toast(text: 'Perizinan santri disetujui.', variant: 'success');
        $this->dispatch('permission-saved');
        $this->dispatch('close-detail-permission');
    }

    public function reject(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('verify', $permission);

        if ($permission->isFinished()) {
            Flux::toast(text: 'Perizinan ini sudah selesai dan tidak dapat ditolak.', variant: 'warning');

            return;
        }

        $this->validate([
            'rejection_excuse' => ['required', 'string', 'max:255'],
        ], [
            'rejection_excuse.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $permission->update([
            'regulation_status' => RegulationStatus::DITOLAK(),
            'rejection_excuse' => $this->rejection_excuse,
        ]);

        Flux::toast(text: 'Perizinan santri ditolak.', variant: 'warning');
        $this->rejection_excuse = '';
        $this->dispatch('permission-saved');
        $this->dispatch('close-detail-permission');
    }
};
?>

<div x-data="{ show: false, showReject: false }"
    x-effect="document.body.classList.toggle('overflow-hidden', show)"
    x-on:open-detail-permission.window="show = true; showReject = false; $wire.load($event.detail.id)"
    x-on:close-detail-permission.window="show = false; showReject = false"
    x-on:keydown.escape.window="if (show) show = false">

    <template x-teleport="body">
        <div x-show="show"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 backdrop-blur-[2px]"
            @click.self="show = false">

            <div x-show="show"
                x-transition:enter="transition ease-out duration-250 transform"
                x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
                role="dialog"
                aria-modal="true"
                aria-labelledby="detail-permission-modal-title"
                class="flex max-h-[92vh] w-full sm:max-w-xl flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700"
                @click.stop>

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.document-magnifying-glass class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 id="detail-permission-modal-title" class="text-[12.5px] font-semibold text-white leading-tight">
                                    Detail &amp; Verifikasi Izin
                                </h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                                    Ringkasan waktu berlaku, riwayat perpanjangan, dan rincian pengajuan
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center cursor-pointer text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                @php
                    $p = $this->permission;
                    $extensions = $this->extensions;
                    $extensionCount = $extensions->count();
                    $latestExtension = $extensions->first();

                    $statusEnum = null;
                    $isFinished = false;
                    $effectiveEndDate = null;
                    $today = now('Asia/Jakarta')->startOfDay();

                    $startDay = null;
                    $initialEndDay = null;
                    $effectiveEndDay = null;
                    $finishedDay = null;

                    $baseDays = null;
                    $totalDays = null;
                    $totalAddedDays = 0;

                    $timeBanner = null;
                    $progressPercent = null;
                    $progressColor = 'bg-sky-500';
                    $progressLabel = null;

                    $formatFullDate = fn ($date) => $date
                        ? $date->copy()->locale('id')->translatedFormat('D, d M Y')
                        : '—';

                    $formatDateTime = fn ($dt) => $dt
                        ? $dt->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') . ' WIB'
                        : '—';

                    if ($p) {
                        $statusEnum = $p->regulation_status instanceof RegulationStatus
                            ? $p->regulation_status
                            : RegulationStatus::from($p->regulation_status);

                        $isFinished = $p->isFinished();
                        $effectiveEndDate = $latestExtension?->last_new_permission_date
                            ?? $p->effective_end_date
                            ?? $p->last_date;

                        $startDay = $p->start_date?->copy()->startOfDay();
                        $initialEndDay = $p->last_date?->copy()->startOfDay();
                        $effectiveEndDay = $effectiveEndDate?->copy()->startOfDay();
                        $finishedDay = $p->actual_finished_date?->copy()->startOfDay();

                        // Durasi inklusif: 1 Des s.d. 3 Des = 3 hari izin
                        if ($startDay && $initialEndDay && $initialEndDay->greaterThanOrEqualTo($startDay)) {
                            $baseDays = (int) $startDay->diffInDays($initialEndDay, false) + 1;
                        }

                        if ($startDay && $effectiveEndDay && $effectiveEndDay->greaterThanOrEqualTo($startDay)) {
                            $totalDays = (int) $startDay->diffInDays($effectiveEndDay, false) + 1;
                        }

                        $totalAddedDays = (int) $extensions->sum(function ($ext): int {
                            if (! $ext->last_previous_permission_date || ! $ext->last_new_permission_date) {
                                return 0;
                            }

                            $prev = $ext->last_previous_permission_date->copy()->startOfDay();
                            $next = $ext->last_new_permission_date->copy()->startOfDay();

                            return max(0, (int) $prev->diffInDays($next, false));
                        });

                        // Banner status waktu & progress bar
                        if ($isFinished) {
                            if ($finishedDay && $effectiveEndDay) {
                                $finishDiff = (int) $effectiveEndDay->diffInDays($finishedDay, false);
                                if ($finishDiff > 0) {
                                    $timeBanner = [
                                        'tone' => 'rose',
                                        'title' => "Selesai terlambat {$finishDiff} hari",
                                        'subtitle' => 'Kembali/selesai pada ' . $formatFullDate($finishedDay) . ' (melewati batas ' . $formatFullDate($effectiveEndDay) . ').',
                                    ];
                                    $progressPercent = 100;
                                    $progressColor = 'bg-rose-500';
                                } elseif ($finishDiff < 0) {
                                    $earlyDays = abs($finishDiff);
                                    $timeBanner = [
                                        'tone' => 'emerald',
                                        'title' => "Selesai {$earlyDays} hari lebih awal",
                                        'subtitle' => 'Diselesaikan pada ' . $formatFullDate($finishedDay) . ', sebelum batas akhir ' . $formatFullDate($effectiveEndDay) . '.',
                                    ];
                                    $progressPercent = $totalDays
                                        ? max(0, min(100, (int) round((((int) $startDay->diffInDays($finishedDay, false) + 1) / $totalDays) * 100)))
                                        : 100;
                                    $progressColor = 'bg-emerald-500';
                                } else {
                                    $timeBanner = [
                                        'tone' => 'emerald',
                                        'title' => 'Selesai tepat waktu',
                                        'subtitle' => 'Diselesaikan sesuai batas akhir pada ' . $formatFullDate($finishedDay) . '.',
                                    ];
                                    $progressPercent = 100;
                                    $progressColor = 'bg-emerald-500';
                                }
                            } else {
                                $timeBanner = [
                                    'tone' => 'sky',
                                    'title' => 'Perizinan telah selesai',
                                    'subtitle' => $finishedDay
                                        ? 'Diselesaikan pada ' . $formatFullDate($finishedDay) . '.'
                                        : 'Tanggal selesai aktual belum tercatat.',
                                ];
                            }
                        } elseif ($statusEnum->equals(RegulationStatus::DITOLAK())) {
                            $timeBanner = [
                                'tone' => 'rose',
                                'title' => 'Pengajuan ditolak',
                                'subtitle' => 'Perizinan ini tidak berlaku dan tidak berjalan.',
                            ];
                        } elseif ($statusEnum->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB())) {
                            $timeBanner = [
                                'tone' => 'amber',
                                'title' => 'Menunggu verifikasi KAMTIB',
                                'subtitle' => $startDay
                                    ? 'Rencana mulai ' . $formatFullDate($startDay) . ($effectiveEndDay ? ' hingga ' . $formatFullDate($effectiveEndDay) : ' (tanggal akhir belum ditentukan).')
                                    : 'Menunggu peninjauan dan penetapan tanggal akhir.',
                            ];
                        } elseif ($statusEnum->equals(RegulationStatus::DIJADWALKAN())) {
                            $daysUntilStart = $startDay ? (int) $today->diffInDays($startDay, false) : null;
                            $timeBanner = [
                                'tone' => 'indigo',
                                'title' => $daysUntilStart === null
                                    ? 'Terjadwal'
                                    : ($daysUntilStart > 1
                                        ? "Mulai dalam {$daysUntilStart} hari lagi"
                                        : ($daysUntilStart === 1 ? 'Mulai besok' : 'Jadwal mulai hari ini')),
                                'subtitle' => 'Berlaku ' . $formatFullDate($startDay) . ($effectiveEndDay ? ' s.d. ' . $formatFullDate($effectiveEndDay) : ''),
                            ];
                            $progressPercent = 0;
                            $progressColor = 'bg-indigo-500';
                        } elseif ($statusEnum->equals(RegulationStatus::KADALUARSA())) {
                            $timeBanner = [
                                'tone' => 'orange',
                                'title' => 'Perizinan kadaluarsa',
                                'subtitle' => $effectiveEndDay
                                    ? 'Masa berlaku berakhir pada ' . $formatFullDate($effectiveEndDay) . '.'
                                    : 'Masa berlaku perizinan telah berakhir.',
                            ];
                            $progressPercent = 100;
                            $progressColor = 'bg-orange-500';
                        } elseif ($effectiveEndDay) {
                            $daysRemaining = (int) $today->diffInDays($effectiveEndDay, false);

                            if ($daysRemaining < 0) {
                                $overdueDays = abs($daysRemaining);
                                $timeBanner = [
                                    'tone' => 'rose',
                                    'title' => "Melewati batas {$overdueDays} hari",
                                    'subtitle' => 'Seharusnya selesai pada ' . $formatFullDate($effectiveEndDay) . '. Segera tindak lanjuti atau perpanjang izin.',
                                ];
                                $progressPercent = 100;
                                $progressColor = 'bg-rose-500';
                                $progressLabel = "Terlambat {$overdueDays} hari";
                            } elseif ($daysRemaining === 0) {
                                $timeBanner = [
                                    'tone' => 'amber',
                                    'title' => 'Berakhir hari ini',
                                    'subtitle' => 'Batas akhir izin hari ini (' . $formatFullDate($effectiveEndDay) . ').',
                                ];
                                $progressPercent = 100;
                                $progressColor = 'bg-amber-500';
                                $progressLabel = $totalDays ? "Hari ke-{$totalDays} dari {$totalDays} hari" : 'Hari terakhir';
                            } elseif ($daysRemaining === 1) {
                                $elapsed = $startDay ? max(1, (int) $startDay->diffInDays($today, false) + 1) : null;
                                $timeBanner = [
                                    'tone' => 'sky',
                                    'title' => 'Sisa 1 hari (berakhir besok)',
                                    'subtitle' => 'Batas akhir pada ' . $formatFullDate($effectiveEndDay) . '.',
                                ];
                                if ($totalDays && $elapsed !== null) {
                                    $progressPercent = max(0, min(100, (int) round(($elapsed / $totalDays) * 100)));
                                    $progressLabel = "Hari ke-{$elapsed} dari {$totalDays} hari";
                                }
                                $progressColor = 'bg-sky-500';
                            } else {
                                $elapsed = $startDay ? max(0, (int) $startDay->diffInDays($today, false) + 1) : null;
                                $timeBanner = [
                                    'tone' => 'emerald',
                                    'title' => "Berjalan · sisa {$daysRemaining} hari lagi",
                                    'subtitle' => 'Batas akhir pada ' . $formatFullDate($effectiveEndDay) . '.',
                                ];
                                if ($totalDays && $elapsed !== null && $today->greaterThanOrEqualTo($startDay)) {
                                    $progressPercent = max(0, min(100, (int) round(($elapsed / $totalDays) * 100)));
                                    $progressLabel = "Hari ke-{$elapsed} dari {$totalDays} hari";
                                } elseif ($totalDays) {
                                    $progressPercent = 0;
                                    $progressLabel = "Belum dimulai ({$totalDays} hari)";
                                }
                                $progressColor = 'bg-emerald-500';
                            }
                        } else {
                            $timeBanner = [
                                'tone' => 'amber',
                                'title' => 'Batas akhir belum ditentukan',
                                'subtitle' => 'Tanggal mulai: ' . $formatFullDate($startDay) . '.',
                            ];
                        }

                        $bannerClasses = match ($timeBanner['tone'] ?? 'zinc') {
                            'emerald' => 'border-emerald-200/80 bg-emerald-50/75 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/35 dark:text-emerald-100',
                            'sky' => 'border-sky-200/80 bg-sky-50/75 text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/35 dark:text-sky-100',
                            'indigo' => 'border-indigo-200/80 bg-indigo-50/75 text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/35 dark:text-indigo-100',
                            'amber' => 'border-amber-200/80 bg-amber-50/80 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/35 dark:text-amber-100',
                            'orange' => 'border-orange-200/80 bg-orange-50/80 text-orange-900 dark:border-orange-900/60 dark:bg-orange-950/35 dark:text-orange-100',
                            'rose' => 'border-rose-200/80 bg-rose-50/80 text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/35 dark:text-rose-100',
                            default => 'border-slate-200 bg-slate-50 text-slate-800 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-200',
                        };

                        $bannerDotClass = match ($timeBanner['tone'] ?? 'zinc') {
                            'emerald' => 'bg-emerald-500',
                            'sky' => 'bg-sky-500',
                            'indigo' => 'bg-indigo-500',
                            'amber' => 'bg-amber-500',
                            'orange' => 'bg-orange-500',
                            'rose' => 'bg-rose-500',
                            default => 'bg-slate-400',
                        };
                    }
                @endphp

                {{-- BODY --}}
                <div class="flex-1 overflow-y-auto overscroll-contain px-4 sm:px-5 py-3.5 space-y-3.5 text-xs">
                    <div wire:loading wire:target="load" class="space-y-3 py-1">
                        <div class="h-14 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-36 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-28 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                    </div>

                    <div wire:loading.remove wire:target="load">
                        @if ($p)
                            <div class="space-y-3.5">
                                {{-- 1. IDENTITAS SANTRI --}}
                                <div class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3 dark:border-zinc-700/80 dark:bg-zinc-800/50">
                                    <div class="flex items-start justify-between gap-2.5">
                                        <div class="min-w-0">
                                            <div class="text-[13px] font-bold text-slate-900 dark:text-white truncate">
                                                {{ $p->santri?->name ?? '—' }}
                                            </div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10.5px] text-slate-500 dark:text-zinc-400">
                                                <span class="font-mono tabular-nums">NIS {{ $p->santri?->nis ?? '—' }}</span>
                                                <span>·</span>
                                                <span>{{ $p->santri?->formalInstitutionClass?->name ?? '—' }}</span>
                                                <span>·</span>
                                                <span>
                                                    {{ $p->santri?->area?->name ?? '—' }}@if ($p->santri?->room_number) (Kmr {{ $p->santri->room_number }})@endif
                                                </span>
                                            </div>
                                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                <flux:badge size="sm" :color="$p->is_sick ? 'rose' : 'sky'">
                                                    {{ $p->is_sick ? 'Izin Sakit' : 'Izin Non-Sakit' }}
                                                </flux:badge>
                                                <flux:badge size="sm" :color="$p->is_home ? 'indigo' : 'zinc'">
                                                    {{ $p->is_home ? 'Pulang' : 'Tidak Pulang' }}
                                                </flux:badge>
                                                @if ($p->is_due && ! $isFinished)
                                                    <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                                @endif
                                            </div>
                                        </div>

                                        @if ($statusEnum)
                                            @php
                                                $badgeColor = $isFinished
                                                    ? 'sky'
                                                    : match ($statusEnum->value) {
                                                        RegulationStatus::AKTIF()->value => 'emerald',
                                                        RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value => 'amber',
                                                        RegulationStatus::DITOLAK()->value => 'rose',
                                                        RegulationStatus::DIJADWALKAN()->value => 'indigo',
                                                        RegulationStatus::SELESAI()->value => 'sky',
                                                        RegulationStatus::KADALUARSA()->value => 'orange',
                                                        default => 'zinc',
                                                    };
                                            @endphp
                                            <flux:badge size="sm" :color="$badgeColor" class="shrink-0">
                                                {{ $isFinished ? 'Selesai' : $statusEnum->label }}
                                            </flux:badge>
                                        @endif
                                    </div>
                                </div>

                                {{-- 2. RINGKASAN WAKTU & DURASI PERIZINAN --}}
                                <section class="rounded-2xl border border-slate-200/80 bg-white p-3.5 space-y-3 dark:border-zinc-700/80 dark:bg-zinc-900/60">
                                    <header class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                            <flux:icon.clock class="size-3.5 text-sky-600 dark:text-sky-400" />
                                            <span>Informasi Waktu &amp; Masa Berlaku</span>
                                        </div>
                                        @if ($totalDays !== null)
                                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10.5px] font-bold tabular-nums text-slate-700 dark:bg-zinc-800 dark:text-zinc-200">
                                                Total {{ $totalDays }} hari
                                            </span>
                                        @endif
                                    </header>

                                    {{-- Status Waktu Real-Time --}}
                                    @if ($timeBanner)
                                        <div class="flex items-start gap-2.5 rounded-xl border px-3 py-2 {{ $bannerClasses }}">
                                            <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $bannerDotClass }}"></span>
                                            <div class="min-w-0">
                                                <div class="font-bold leading-tight">{{ $timeBanner['title'] }}</div>
                                                <p class="mt-0.5 text-[11px] leading-relaxed opacity-85">{{ $timeBanner['subtitle'] }}</p>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Progress Bar Rentang Izin --}}
                                    @if ($progressPercent !== null && $startDay && $effectiveEndDay)
                                        <div class="space-y-1">
                                            <div class="flex items-center justify-between gap-2 text-[10px] text-slate-500 dark:text-zinc-400 tabular-nums">
                                                <span>{{ $progressLabel ?? ($isFinished ? 'Periode telah berakhir' : 'Progres durasi') }}</span>
                                                <span class="font-semibold">{{ $progressPercent }}%</span>
                                            </div>
                                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-zinc-800">
                                                <div class="h-full rounded-full transition-all duration-300 {{ $progressColor }}"
                                                    style="width: {{ $progressPercent }}%">
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Grid 4 Titik Waktu Utama --}}
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 dark:border-zinc-700/70 dark:bg-zinc-800/40">
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-zinc-400">Mulai Izin</div>
                                            <div class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-white">
                                                {{ $formatFullDate($startDay) }}
                                            </div>
                                        </div>

                                        <div class="rounded-xl border px-3 py-2 {{ $extensionCount > 0 ? 'border-indigo-200 bg-indigo-50/60 dark:border-indigo-900/60 dark:bg-indigo-950/25' : 'border-slate-200/70 bg-slate-50/70 dark:border-zinc-700/70 dark:bg-zinc-800/40' }}">
                                            <div class="flex items-center justify-between gap-2 text-[10px] font-medium {{ $extensionCount > 0 ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-500 dark:text-zinc-400' }}">
                                                <span>{{ $extensionCount > 0 ? 'Batas Akhir Aktif (Diperpanjang)' : 'Batas Akhir' }}</span>
                                            </div>
                                            <div class="mt-0.5 font-semibold tabular-nums {{ $effectiveEndDay ? ($extensionCount > 0 ? 'text-indigo-900 dark:text-indigo-100' : 'text-slate-900 dark:text-white') : 'text-rose-600 dark:text-rose-400' }}">
                                                {{ $effectiveEndDay ? $formatFullDate($effectiveEndDay) : 'Belum diisi' }}
                                            </div>
                                        </div>

                                        <div class="rounded-xl border border-slate-200/70 bg-slate-50/40 px-3 py-2 dark:border-zinc-700/70 dark:bg-zinc-800/25">
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-zinc-400">Batas Akhir Awal</div>
                                            <div class="mt-0.5 font-medium tabular-nums {{ $extensionCount > 0 ? 'text-slate-500 line-through dark:text-zinc-400' : 'text-slate-800 dark:text-zinc-200' }}">
                                                {{ $initialEndDay ? $formatFullDate($initialEndDay) : 'Belum diisi' }}
                                            </div>
                                            @if ($baseDays !== null)
                                                <div class="mt-0.5 text-[10px] text-slate-400 tabular-nums">
                                                    Durasi awal: {{ $baseDays }} hari
                                                </div>
                                            @endif
                                        </div>

                                        <div class="rounded-xl border px-3 py-2 {{ $finishedDay ? 'border-emerald-200/80 bg-emerald-50/50 dark:border-emerald-900/50 dark:bg-emerald-950/20' : 'border-slate-200/70 bg-slate-50/40 dark:border-zinc-700/70 dark:bg-zinc-800/25' }}">
                                            <div class="text-[10px] font-medium {{ $finishedDay ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-zinc-400' }}">
                                                Selesai / Kembali Aktual
                                            </div>
                                            <div class="mt-0.5 font-semibold tabular-nums {{ $finishedDay ? 'text-emerald-900 dark:text-emerald-200' : 'text-slate-400 dark:text-zinc-500' }}">
                                                {{ $finishedDay ? $formatFullDate($finishedDay) : 'Belum selesai' }}
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Breakdown Durasi & Catatan Perjalanan Waktu --}}
                                    @if ($extensionCount > 0 && $baseDays !== null && $totalDays !== null)
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl bg-indigo-50/50 px-3 py-2 text-[11px] text-indigo-900 tabular-nums dark:bg-indigo-950/25 dark:text-indigo-200">
                                            <flux:icon.arrow-path class="size-3.5 shrink-0 text-indigo-600 dark:text-indigo-400" />
                                            <span>
                                                Durasi awal <strong>{{ $baseDays }} hari</strong>
                                                + perpanjangan <strong>{{ $totalAddedDays }} hari</strong> ({{ $extensionCount }}×)
                                                = <strong>{{ $totalDays }} hari</strong> total.
                                            </span>
                                        </div>
                                    @endif

                                    @if ($p->tp_to_p_date)
                                        <div class="flex items-center gap-2 rounded-xl border border-amber-200/80 bg-amber-50/60 px-3 py-2 text-[11px] text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/25 dark:text-amber-200">
                                            <flux:icon.home class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                                            <span>
                                                Dialihkan dari <strong>Tidak Pulang → Pulang</strong> pada
                                                <strong class="tabular-nums">{{ $formatFullDate($p->tp_to_p_date) }}</strong>.
                                            </span>
                                        </div>
                                    @endif

                                    @if ($p->violations->isNotEmpty())
                                        <div class="space-y-1.5">
                                            @foreach ($p->violations as $vio)
                                                <div wire:key="detail-perm-vio-{{ $vio->id }}"
                                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200/70 bg-rose-50/60 px-3 py-2 text-[11px] dark:border-rose-900/50 dark:bg-rose-950/25">
                                                    <div class="flex items-center gap-1.5 min-w-0">
                                                        <flux:icon.exclamation-triangle class="size-3.5 shrink-0 text-rose-600 dark:text-rose-400" />
                                                        <span class="font-semibold text-rose-800 dark:text-rose-200">
                                                            {{ $vio->violation_type->label }}
                                                        </span>
                                                        <span class="tabular-nums text-rose-700/90 dark:text-rose-300/90">
                                                            · {{ $vio->day_count ?? 0 }} hari
                                                        </span>
                                                    </div>
                                                    @if ($vio->is_exemption)
                                                        <flux:badge size="sm" color="sky">Dispensasi</flux:badge>
                                                    @elseif (! $vio->is_verified)
                                                        <flux:badge size="sm" color="amber">Belum diverifikasi</flux:badge>
                                                    @else
                                                        <flux:badge size="sm" color="emerald">Terverifikasi</flux:badge>
                                                    @endif
                                                </div>
                                                @if ($vio->is_exemption && $vio->exemption_excuse)
                                                    <p class="px-1 text-[10.5px] text-sky-700 dark:text-sky-300">
                                                        Alasan dispensasi: {{ $vio->exemption_excuse }}
                                                    </p>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif

                                    {{-- Timestamp Input --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2 text-[10px] text-slate-400 dark:border-zinc-800 dark:text-zinc-500">
                                        <span class="tabular-nums">
                                            Dicatat: {{ $formatDateTime($p->created_at) }}
                                        </span>
                                        @if ($p->updated_at && $p->created_at && $p->updated_at->ne($p->created_at))
                                            <span class="tabular-nums">
                                                Diperbarui: {{ $formatDateTime($p->updated_at) }}
                                            </span>
                                        @endif
                                    </div>
                                </section>

                                {{-- 3. TIMELINE RIWAYAT PERPANJANGAN --}}
                                <section class="rounded-2xl border border-indigo-200/75 bg-indigo-50/35 p-3.5 space-y-3 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 font-semibold text-indigo-800 dark:text-indigo-200">
                                            <flux:icon.calendar-days class="size-3.5" />
                                            <span>Riwayat Perpanjangan</span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            @if ($totalAddedDays > 0)
                                                <flux:badge size="sm" color="emerald">
                                                    +{{ $totalAddedDays }} hari
                                                </flux:badge>
                                            @endif
                                            <flux:badge size="sm" :color="$extensionCount > 0 ? 'indigo' : 'zinc'">
                                                {{ $extensionCount }}× diajukan
                                            </flux:badge>
                                        </div>
                                    </div>

                                    @if ($extensions->isNotEmpty())
                                        <div class="relative space-y-2.5 pl-4 before:absolute before:bottom-3 before:left-[5px] before:top-3 before:w-px before:bg-indigo-200 dark:before:bg-indigo-800/70">
                                            @foreach ($extensions as $ext)
                                                @php
                                                    $isLatest = $loop->first;
                                                    $extPrev = $ext->last_previous_permission_date?->copy()->startOfDay();
                                                    $extNext = $ext->last_new_permission_date?->copy()->startOfDay();
                                                    $addedDays = ($extPrev && $extNext)
                                                        ? max(0, (int) $extPrev->diffInDays($extNext, false))
                                                        : null;
                                                    $extLateViolation = $ext->violations->first();
                                                @endphp

                                                <div wire:key="detail-ext-{{ $ext->id }}" class="relative">
                                                    {{-- Titik Timeline --}}
                                                    <span aria-hidden="true"
                                                        class="absolute -left-4 top-3.5 size-2.5 rounded-full ring-2 ring-white dark:ring-zinc-900 {{ $isLatest ? 'bg-indigo-600 dark:bg-indigo-400' : 'bg-indigo-300 dark:bg-indigo-700' }}">
                                                    </span>

                                                    <div class="rounded-xl border p-3 space-y-2.5 {{ $isLatest ? 'border-indigo-300/90 bg-white shadow-xs dark:border-indigo-700/70 dark:bg-zinc-900' : 'border-indigo-100 bg-white/80 dark:border-indigo-900/40 dark:bg-zinc-900/70' }}">
                                                        {{-- Baris Header Siklus --}}
                                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                                            <div class="flex flex-wrap items-center gap-1.5">
                                                                <span class="font-bold text-indigo-800 dark:text-indigo-200">
                                                                    Perpanjangan ke-{{ $ext->renewal_cycle }}
                                                                </span>
                                                                @if ($isLatest)
                                                                    <flux:badge size="sm" color="indigo">Terbaru</flux:badge>
                                                                @endif
                                                                @if ($ext->is_due && ! $isFinished)
                                                                    <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                                                @endif
                                                                @if ($addedDays !== null)
                                                                    <flux:badge size="sm" color="emerald">
                                                                        +{{ $addedDays }} hari
                                                                    </flux:badge>
                                                                @endif
                                                            </div>

                                                            <span class="text-[10px] font-medium capitalize text-slate-500 dark:text-zinc-400">
                                                                {{ $ext->submission_method ?: '—' }}
                                                            </span>
                                                        </div>

                                                        {{-- Perubahan Rentang Tanggal --}}
                                                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto_1fr] items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-2 dark:bg-zinc-800/60">
                                                            <div>
                                                                <div class="text-[9.5px] uppercase tracking-wider text-slate-400">Dari Batas</div>
                                                                <div class="font-medium tabular-nums text-slate-500 line-through dark:text-zinc-400">
                                                                    {{ $formatFullDate($extPrev) }}
                                                                </div>
                                                            </div>
                                                            <flux:icon.arrow-right class="hidden sm:block size-3.5 text-indigo-400" />
                                                            <div class="sm:text-right">
                                                                <div class="text-[9.5px] uppercase tracking-wider text-indigo-500 dark:text-indigo-400">Menjadi</div>
                                                                <div class="font-bold tabular-nums text-slate-900 dark:text-white">
                                                                    {{ $formatFullDate($extNext) }}
                                                                </div>
                                                            </div>
                                                        </div>

                                                        {{-- Keterlambatan Pengajuan Perpanjangan (jika ada) --}}
                                                        @if ($extLateViolation)
                                                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200/80 bg-amber-50/75 px-2.5 py-1.5 text-[10.5px] text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                                                                <span class="inline-flex items-center gap-1 font-medium">
                                                                    <flux:icon.exclamation-triangle class="size-3 shrink-0 text-amber-600 dark:text-amber-400" />
                                                                    {{ $extLateViolation->violation_type->label }}:
                                                                    <strong class="tabular-nums">{{ $extLateViolation->day_count ?? 0 }} hari</strong>
                                                                </span>
                                                                @if ($extLateViolation->is_exemption)
                                                                    <flux:badge size="sm" color="sky">Dispensasi</flux:badge>
                                                                @elseif (! $extLateViolation->is_verified)
                                                                    <flux:badge size="sm" color="amber">Belum diverifikasi</flux:badge>
                                                                @endif
                                                            </div>
                                                        @endif

                                                        {{-- Alasan --}}
                                                        @if ($ext->reason)
                                                            <p class="text-[11px] leading-relaxed text-slate-700 dark:text-zinc-300">
                                                                <span class="text-slate-400 dark:text-zinc-500">Alasan:</span>
                                                                {{ $ext->reason }}
                                                            </p>
                                                        @endif

                                                        {{-- Metadata Pengajuan & Lampiran --}}
                                                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 border-t border-slate-100 pt-2 text-[10px] text-slate-500 dark:border-zinc-800 dark:text-zinc-400">
                                                            <div class="space-y-0.5">
                                                                <div>
                                                                    Pemohon: <span class="font-medium text-slate-700 dark:text-zinc-200">{{ $ext->applicant_name ?: '—' }}</span>
                                                                </div>
                                                                <div class="tabular-nums">
                                                                    Dicatat: {{ $formatDateTime($ext->created_at) }}
                                                                    @if ($ext->created_at)
                                                                        <span class="text-slate-400">({{ $ext->created_at->diffForHumans() }})</span>
                                                                    @endif
                                                                </div>
                                                            </div>

                                                            @if ($ext->attachment)
                                                                <a href="{{ Storage::url($ext->attachment) }}"
                                                                    target="_blank" rel="noopener"
                                                                    class="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-1 text-[10px] font-semibold text-sky-700 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300 transition">
                                                                    <flux:icon.photo class="size-3" />
                                                                    Lihat Bukti
                                                                </a>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-dashed border-indigo-200/90 bg-white/60 px-3 py-3 text-[11px] text-slate-500 dark:border-indigo-900/50 dark:bg-zinc-900/40 dark:text-zinc-400">
                                            Belum ada perpanjangan yang diajukan untuk izin ini. Batas akhir masih menggunakan tanggal awal.
                                        </div>
                                    @endif
                                </section>

                                {{-- 4. RINCIAN PENGAJUAN LAINNYA --}}
                                @if (
                                    $p->permissionType
                                    || ($p->is_sick && $p->serviceType)
                                    || ($p->is_sick && $p->anamnesias->isNotEmpty())
                                    || $p->note_necessity
                                    || $p->applicant_name
                                    || $p->applicant_phone_number
                                    || $p->rejection_excuse
                                )
                                    <section class="rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-zinc-700/80 dark:bg-zinc-900/60">
                                        <header class="mb-2 flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                            <flux:icon.document-text class="size-3.5 text-slate-400" />
                                            <span>Rincian Pengajuan</span>
                                        </header>

                                        <dl class="divide-y divide-slate-100 dark:divide-zinc-800">
                                            @if ($p->permissionType)
                                                <div class="flex justify-between py-2 gap-3">
                                                    <dt class="text-slate-500 dark:text-zinc-400">Jenis Izin</dt>
                                                    <dd class="font-semibold text-slate-900 dark:text-white">{{ $p->permissionType->name }}</dd>
                                                </div>
                                            @endif
                                            @if ($p->is_sick && $p->serviceType)
                                                <div class="flex justify-between py-2 gap-3">
                                                    <dt class="text-slate-500 dark:text-zinc-400">Layanan Kesehatan</dt>
                                                    <dd class="font-semibold text-slate-900 dark:text-white">{{ $p->serviceType->name }}</dd>
                                                </div>
                                            @endif
                                            @if ($p->is_sick && $p->anamnesias->isNotEmpty())
                                                <div class="py-2 space-y-1.5">
                                                    <dt class="text-slate-500 dark:text-zinc-400">Anamnesa</dt>
                                                    <dd class="space-y-1">
                                                        @foreach ($p->anamnesias as $anamnesia)
                                                            <div class="rounded-lg bg-rose-50/70 dark:bg-rose-950/30 px-2.5 py-1.5 text-[11px]">
                                                                <span class="font-semibold text-rose-800 dark:text-rose-200">{{ $anamnesia->name }}</span>
                                                                @if ($anamnesia->pivot?->notes)
                                                                    <span class="text-slate-600 dark:text-zinc-300"> — {{ $anamnesia->pivot->notes }}</span>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </dd>
                                                </div>
                                            @endif
                                            @if ($p->note_necessity)
                                                <div class="py-2">
                                                    <dt class="text-slate-500 dark:text-zinc-400 mb-0.5">
                                                        {{ $p->is_sick ? 'Catatan' : 'Keperluan' }}
                                                    </dt>
                                                    <dd class="leading-relaxed text-slate-800 dark:text-zinc-200">{{ $p->note_necessity }}</dd>
                                                </div>
                                            @endif
                                            @if ($p->applicant_name || $p->applicant_phone_number)
                                                <div class="py-2">
                                                    <dt class="text-slate-500 dark:text-zinc-400 mb-0.5">Pemohon</dt>
                                                    <dd class="text-slate-800 dark:text-zinc-200">
                                                        {{ $p->applicant_name ?? '—' }}
                                                        @if ($p->applicant_family_status) ({{ $p->applicant_family_status }}) @endif
                                                        @if ($p->applicant_phone_number) · <span class="font-mono tabular-nums">{{ $p->applicant_phone_number }}</span> @endif
                                                    </dd>
                                                </div>
                                            @endif
                                            @if ($p->rejection_excuse)
                                                <div class="py-2">
                                                    <dt class="text-rose-600 dark:text-rose-400 mb-0.5 font-medium">Alasan Penolakan</dt>
                                                    <dd class="text-rose-700 dark:text-rose-300">{{ $p->rejection_excuse }}</dd>
                                                </div>
                                            @endif
                                        </dl>
                                    </section>
                                @endif

                                {{-- 5. VERIFIKASI KAMTIB --}}
                                @if ($statusEnum?->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()) && ! $isFinished)
                                    @can('verify', $p)
                                        <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-3.5 space-y-2 dark:border-amber-900/50 dark:bg-amber-950/30">
                                            <p class="text-[11px] font-medium text-amber-800 dark:text-amber-300">
                                                Periksa atau sesuaikan tanggal akhir sebelum menyetujui perizinan.
                                            </p>
                                            <flux:input type="date" wire:model.live="last_date" label="Tanggal Akhir / Selesai"
                                                :min="$p->start_date?->toDateString()" required size="sm" />
                                            @if ($this->approvalDurationDays !== null)
                                                <p class="text-[10.5px] font-medium text-amber-800/90 tabular-nums dark:text-amber-300/90">
                                                    Estimasi total durasi izin: <strong>{{ $this->approvalDurationDays }} hari</strong>
                                                    (terhitung sejak {{ $formatFullDate($startDay) }}).
                                                </p>
                                            @endif
                                        </div>
                                    @endcan
                                @endif

                                <div x-show="showReject" x-cloak class="pt-1">
                                    <flux:input wire:model="rejection_excuse" label="Alasan Penolakan" placeholder="Wajib diisi..." size="sm" />
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- FOOTER --}}
                <div class="shrink-0 flex flex-wrap items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" @click="show = false"
                        class="cursor-pointer px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                        Tutup
                    </button>

                    @if ($statusEnum?->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()) && ! $isFinished)
                        @can('verify', $p)
                            <button type="button" x-show="!showReject" @click="showReject = true"
                                class="cursor-pointer px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-rose-600 hover:bg-rose-700 transition">
                                Tolak
                            </button>
                            <button type="button" x-show="showReject" x-cloak wire:click="reject" wire:loading.attr="disabled"
                                class="cursor-pointer px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-rose-600 hover:bg-rose-700 transition">
                                Konfirmasi Tolak
                            </button>
                            <button type="button" x-show="!showReject" wire:click="approve" wire:loading.attr="disabled"
                                class="cursor-pointer px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 transition">
                                Setujui
                            </button>
                        @endcan
                    @endif

                    @if ($statusEnum?->equals(RegulationStatus::AKTIF(), RegulationStatus::KADALUARSA()) && ! $isFinished)
                        @can('create', [\App\Models\PermissionExtension::class, $p])
                            <button type="button"
                                x-on:click="$dispatch('open-create-extension', { permissionId: {{ $permissionId }} })"
                                class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full
                                    text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/50
                                    border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-100 transition">
                                <flux:icon.calendar-days class="size-3.5" />
                                Perpanjang Izin
                            </button>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>