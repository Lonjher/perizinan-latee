<?php

    use App\Enums\RegulationStatus;
use App\Models\Santri;
use App\Models\SantriPermission;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?int $santriId = null;

    public function load(int $id): void
    {
        $this->authorize('viewAny', SantriPermission::class);

        $this->santriId = $id;
        unset($this->santri);
    }

    #[On('permission-saved')]
    #[On('extension-saved')]
    public function refreshHistory(): void
    {
        if (!$this->santriId) {
            return;
        }

        unset($this->santri);
    }

    #[Computed]
    public function santri(): ?Santri
    {
        if (!$this->santriId) {
            return null;
        }

        return Santri::query()
            ->with([
                'area:id,name',
                'formalInstitutionClass:id,name,formal_institution_id',
                'formalInstitutionClass.formalInstitution:id,name',
                'permissions' => function ($query): void {
                    $query
                        ->whereDate('start_date', '>=', now()->subYear()->toDateString())
                        ->whereDate('start_date', '<=', now()->toDateString())
                        ->with([
                            'permissionType:id,name',
                            'serviceType:id,name',
                            'anamnesias:id,name',
                            'extensions',
                            'violations',
                        ])
                        ->orderByDesc('start_date')
                        ->orderByDesc('id');
                },
            ])
            ->find($this->santriId);
    }
};
?>

<div x-data="{ show: false }" x-effect="document.body.classList.toggle('overflow-hidden', show)"
    x-on:open-history-santri.window="show = true; $wire.load($event.detail.id)"
    x-on:close-history-santri.window="show = false" x-on:keydown.escape.window="if (show) show = false">

    <template x-teleport="body">
        <div x-show="show" x-cloak x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 backdrop-blur-[2px]"
            @click.self="show = false">

            <div x-show="show" x-transition:enter="transition ease-out duration-250 transform"
                x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95" role="dialog"
                aria-modal="true" aria-labelledby="santri-history-modal-title"
                class="flex max-h-[92vh] w-full sm:max-w-3xl flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700" @click.stop>

                @php
                                        $s = $this->santri;
                    $permissions = $s?->permissions ?? collect();
                    $totalPermissions = $permissions->count();
                    $sickCount = $permissions->where('is_sick', true)->count();
                    $nonSickCount = $totalPermissions - $sickCount;
                    $extensionTotal = $permissions->sum(fn($p) => $p->extensions->count());
                    $violationTotal = $permissions->sum(fn($p) => $p->violations->count());
                    $institutionName = $s?->formalInstitutionClass?->formalInstitution?->name;
                    $className = $s?->formalInstitutionClass?->name;
                    $allPermissionIds = $permissions->pluck('id')->map(fn($id) => (int) $id)->values()->all();
                    $defaultExpandedIds = $permissions->isNotEmpty() ? [(int) $permissions->first()->id] : [];
                @endphp

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.clock class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 id="santri-history-modal-title"
                                    class="text-[12.5px] font-semibold text-white leading-tight truncate">
                                    Riwayat Perizinan Santri
                                </h3>
                                <p class="text-[10px] text-white/80 mt-0.5 leading-tight truncate">
                                    Perizinan satu tahun terakhir
                                    @if ($s)
                                        · {{ $s->name }}
                                    @endif
                                </p>
                            </div>
                        </div>

                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center cursor-pointer
                                   text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <div class="flex-1 overflow-y-auto overscroll-contain px-4 sm:px-5 py-4 space-y-4 text-xs">
                    {{-- Skeleton Loading --}}
                    <div wire:loading wire:target="load" class="space-y-3 py-1">
                        <div class="h-16 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            <div class="h-14 animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-14 animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-14 animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-14 animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>
                        <div class="h-32 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-32 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                    </div>

                    {{-- Konten Riwayat --}}
                    <div wire:loading.remove wire:target="load" class="space-y-4">
                        @if ($s)
                            {{-- Identitas Santri --}}
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between rounded-2xl border border-sky-200/80 bg-sky-50/70 p-3.5 dark:border-sky-900/60 dark:bg-sky-950/30">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div
                                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white font-display text-sm font-bold shadow-sm shadow-sky-500/20">
                                        {{ strtoupper(mb_substr($s->name, 0, 1)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="truncate text-sm font-bold text-slate-900 dark:text-white">
                                                {{ $s->name }}
                                            </span>
                                            <flux:badge size="sm" :color="$s->status ? 'emerald' : 'zinc'">
                                                {{ $s->status ? 'Aktif' : 'Nonaktif' }}
                                            </flux:badge>
                                        </div>
                                        <div
                                            class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10.5px] text-slate-600 dark:text-sky-200/80">
                                            <span class="font-mono tabular-nums">NIS {{ $s->nis }}</span>
                                            <span>·</span>
                                            <span>
                                                @if ($institutionName)
                                                    {{ $institutionName }} —
                                                @endif
                                                {{ $className ?? '—' }}
                                            </span>
                                            <span>·</span>
                                            <span>
                                                {{ $s->area?->name ?? '—' }}@if ($s->room_number) (Kmr {{
                                                $s->room_number }})@endif
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Ringkasan Angka 1 Tahun Terakhir --}}
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div
                                    class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2.5 text-center dark:border-zinc-700/80 dark:bg-zinc-800/50">
                                    <div class="text-base font-extrabold tabular-nums text-slate-900 dark:text-white">
                                        {{ $totalPermissions }}
                                    </div>
                                    <div class="text-[10px] font-medium text-slate-500 dark:text-zinc-400">
                                        Total Izin
                                    </div>
                                </div>

                                <div
                                    class="rounded-xl border border-emerald-200/80 bg-emerald-50/60 px-3 py-2.5 text-center dark:border-emerald-900/50 dark:bg-emerald-950/25">
                                    <div
                                        class="text-base font-extrabold tabular-nums text-emerald-700 dark:text-emerald-300">
                                        {{ $sickCount }} <span class="text-xs font-semibold text-slate-400">/</span> {{
                                        $nonSickCount }}
                                    </div>
                                    <div class="text-[10px] font-medium text-emerald-700/80 dark:text-emerald-400/80">
                                        Sakit / Non-Sakit
                                    </div>
                                </div>

                                <div
                                    class="rounded-xl border border-indigo-200/80 bg-indigo-50/60 px-3 py-2.5 text-center dark:border-indigo-900/50 dark:bg-indigo-950/25">
                                    <div
                                        class="text-base font-extrabold tabular-nums text-indigo-700 dark:text-indigo-300">
                                        {{ $extensionTotal }}
                                    </div>
                                    <div class="text-[10px] font-medium text-indigo-700/80 dark:text-indigo-400/80">
                                        Perpanjangan
                                    </div>
                                </div>

                                <div
                                    class="rounded-xl border border-rose-200/80 bg-rose-50/60 px-3 py-2.5 text-center dark:border-rose-900/50 dark:bg-rose-950/25">
                                    <div class="text-base font-extrabold tabular-nums text-rose-700 dark:text-rose-300">
                                        {{ $violationTotal }}
                                    </div>
                                    <div class="text-[10px] font-medium text-rose-700/80 dark:text-rose-400/80">
                                        Pelanggaran
                                    </div>
                                </div>
                            </div>

                            {{-- Daftar Riwayat Perizinan (Collapsible) --}}
                            @if ($permissions->isNotEmpty())
                                <div wire:key="history-list-{{ $s->id }}" x-data="{
                                        openIds: @js($defaultExpandedIds),
                                        isOpen(id) {
                                            return this.openIds.includes(id);
                                        },
                                        toggle(id) {
                                            this.openIds = this.isOpen(id)
                                                ? this.openIds.filter((item) => item !== id)
                                                : [...this.openIds, id];
                                        },
                                        allExpanded(ids) {
                                            return ids.length > 0 && ids.every((id) => this.openIds.includes(id));
                                        },
                                        toggleAll(ids) {
                                            this.openIds = this.allExpanded(ids) ? [] : [...ids];
                                        },
                                    }" class="space-y-3">

                                    <header class="flex items-center gap-2">
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <flux:icon.document-text class="size-3.5 text-sky-600 dark:text-sky-400" />
                                            <h4
                                                class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                                Daftar Perizinan ({{ $totalPermissions }})
                                            </h4>
                                        </div>
                                        <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                                        @if ($totalPermissions > 1)
                                            <button type="button" @click="toggleAll(@js($allPermissionIds))"
                                                class="shrink-0 cursor-pointer text-[10.5px] font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400 dark:hover:text-sky-300 transition-colors"
                                                x-text="allExpanded(@js($allPermissionIds)) ? 'Tutup semua' : 'Buka semua'">
                                                Buka semua
                                            </button>
                                        @endif
                                    </header>

                                    @foreach ($permissions as $permission)
                                        @php
                                                                            $permissionId = (int) $permission->id;
                                            $rawStatus = $permission->normalizedRegulationStatus();
                                            $isFinished = $permission->isFinished();

                                            $statusLabel = $isFinished
                                                ? 'Selesai'
                                                : ($permission->regulation_status instanceof RegulationStatus
                                                    ? $permission->regulation_status->label
                                                    : ucfirst(str_replace('_', ' ', $rawStatus)));

                                            $statusColor = $isFinished
                                                ? 'sky'
                                                : match ($rawStatus) {
                                                    RegulationStatus::AKTIF()->value => 'emerald',
                                                    RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value => 'amber',
                                                    RegulationStatus::DIJADWALKAN()->value => 'indigo',
                                                    RegulationStatus::DITOLAK()->value => 'rose',
                                                    RegulationStatus::KADALUARSA()->value => 'orange',
                                                    default => 'zinc',
                                                };

                                            $sortedExtensions =
                                                $permission->extensions->sortByDesc('renewal_cycle')->values();
                                            $latestExt = $sortedExtensions->first();
                                            $effectiveEnd = $latestExt?->last_new_permission_date
                                                ?? $permission->effective_end_date
                                                ?? $permission->last_date;
                                            $sortedViolations = $permission->violations->sortByDesc('id')->values();
                                            $extCount = $sortedExtensions->count();
                                            $vioCount = $sortedViolations->count();
                                        @endphp

                                        <section wire:key="history-permission-{{ $permissionId }}"
                                            class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-zinc-700/80 dark:bg-zinc-800/40">

                                            {{-- Header Toggle Kartu Izin --}}
                                            <button type="button" id="history-permission-trigger-{{ $permissionId }}"
                                                @click="toggle({{ $permissionId }})"
                                                :aria-expanded="isOpen({{ $permissionId }})"
                                                aria-controls="history-permission-panel-{{ $permissionId }}"
                                                class="flex w-full cursor-pointer items-start justify-between gap-3 px-3.5 py-3 text-left transition-colors
                                                       hover:bg-slate-50/80 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-500
                                                       sm:px-4 dark:hover:bg-zinc-800/70">

                                                <div class="min-w-0 flex-1 space-y-1.5">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <flux:badge size="sm"
                                                            :color="$permission->is_sick ? 'rose' : 'sky'">
                                                            {{ $permission->is_sick ? 'Izin Sakit' : 'Izin Non-Sakit' }}
                                                        </flux:badge>
                                                        <flux:badge size="sm"
                                                            :color="$permission->is_home ? 'indigo' : 'zinc'">
                                                            {{ $permission->is_home ? 'Pulang' : 'Tidak Pulang' }}
                                                        </flux:badge>
                                                        @if ($permission->is_due && !$isFinished)
                                                            <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                                        @endif
                                                        @if ($permission->tp_to_p_date)
                                                            <flux:badge size="sm" color="amber">
                                                                TP → P ({{ $permission->tp_to_p_date->format('d/m/Y')
                                                                }})
                                                            </flux:badge>
                                                        @endif
                                                    </div>

                                                    <div
                                                        class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600 dark:text-zinc-300">
                                                        <flux:icon.calendar-days
                                                            class="size-3.5 shrink-0 text-slate-400" />
                                                        <span class="font-semibold tabular-nums">
                                                            {{ $permission->start_date?->format('d/m/Y') ?? '—' }}
                                                            –
                                                            {{ $effectiveEnd?->format('d/m/Y') ?? '—' }}
                                                        </span>
                                                        @if ($extCount > 0 && $permission->last_date)
                                                            <span class="text-[10px] text-slate-400 tabular-nums">
                                                                (awal: <span class="line-through">{{
                                                                    $permission->last_date->format('d/m/Y') }}</span>)
                                                            </span>
                                                        @endif
                                                        @if ($permission->actual_finished_date)
                                                            <span class="text-slate-300 dark:text-zinc-600">·</span>
                                                            <span
                                                                class="text-[10.5px] text-emerald-600 dark:text-emerald-400 font-medium tabular-nums">
                                                                Selesai {{
                                                                $permission->actual_finished_date->format('d/m/Y') }}
                                                            </span>
                                                        @endif

                                                        @if ($extCount > 0)
                                                            <span x-show="!isOpen({{ $permissionId }})"
                                                                class="text-[10px] font-medium tabular-nums text-indigo-600 dark:text-indigo-400">
                                                                · {{ $extCount }}× perp.
                                                            </span>
                                                        @endif
                                                        @if ($vioCount > 0)
                                                            <span x-show="!isOpen({{ $permissionId }})"
                                                                class="text-[10px] font-medium tabular-nums text-rose-600 dark:text-rose-400">
                                                                · {{ $vioCount }}× pel.
                                                            </span>
                                                        @endif
                                                    </div>
                                                </div>

                                                <div class="flex shrink-0 items-center gap-2 pt-0.5">
                                                    <flux:badge size="sm" :color="$statusColor">
                                                        {{ $statusLabel }}
                                                    </flux:badge>
                                                    <flux:icon.chevron-down
                                                        class="size-4 shrink-0 text-slate-400 transition-transform duration-200 dark:text-zinc-500"
                                                        x-bind:class="isOpen({{ $permissionId }}) ? 'rotate-180' : ''" />
                                                </div>
                                            </button>

                                            {{-- Konten Detail Collapsible --}}
                                            <div id="history-permission-panel-{{ $permissionId }}" role="region"
                                                aria-labelledby="history-permission-trigger-{{ $permissionId }}"
                                                x-show="isOpen({{ $permissionId }})" x-collapse>
                                                <div
                                                    class="space-y-3 border-t border-slate-100 px-3.5 pb-3.5 pt-3 sm:px-4 sm:pb-4 dark:border-zinc-700/60">
                                                    {{-- Detail Jenis / Layanan / Anamnesa / Catatan --}}
                                                    @if (
                                                            $permission->permissionType
                                                            || ($permission->is_sick && $permission->serviceType)
                                                            || ($permission->is_sick &&
                                                                $permission->anamnesias->isNotEmpty())
                                                                || $permission->note_necessity
                                                                || $permission->rejection_excuse
                                                        )
                                                            <div class="space-y-1.5 text-[11px]">
                                                                @if ($permission->is_sick && $permission->serviceType)
                                                                    <div class="text-slate-600 dark:text-zinc-300">
                                                                        <span
                                                                            class="text-slate-400 dark:text-zinc-500">Layanan:</span>
                                                                        <strong
                                                                            class="font-semibold text-slate-800 dark:text-zinc-100">{{
                                                                            $permission->serviceType->name }}</strong>
                                                                    </div>
                                                                @elseif ($permission->permissionType)
                                                                    <div class="text-slate-600 dark:text-zinc-300">
                                                                        <span
                                                                            class="text-slate-400 dark:text-zinc-500">Jenis
                                                                            Izin:</span>
                                                                        <strong
                                                                            class="font-semibold text-slate-800 dark:text-zinc-100">{{
                                                                            $permission->permissionType->name }}</strong>
                                                                    </div>
                                                                @endif

                                                                @if (
                                                                        $permission->is_sick &&
                                                                                                                                     $permission->anamnesias->isNotEmpty()
                                                                    )
                                                                        <div class="flex flex-wrap gap-1.5 pt-0.5">
                                                                            @foreach ($permission->anamnesias as $anamnesia)
                                                                                <span
                                                                                    wire:key="history-anamnesia-{{ $permissionId }}-{{ $anamnesia->id }}"
                                                                                    class="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2 py-0.5 text-[10.5px] font-medium text-rose-700 ring-1 ring-rose-200/70 dark:bg-rose-950/35 dark:text-rose-200 dark:ring-rose-900/60">
                                                                                    {{ $anamnesia->name }}
                                                                                    @if ($anamnesia->pivot?->notes)
                                                                                        <span
                                                                                            class="font-normal text-rose-600/80 dark:text-rose-300/80">·
                                                                                            {{ $anamnesia->pivot->notes
                                                                                            }}</span>
                                                                                    @endif
                                                                                </span>
                                                                            @endforeach
                                                                        </div>
                                                                @endif

                                                                @if ($permission->note_necessity)
                                                                    <p
                                                                        class="text-slate-600 dark:text-zinc-300 leading-relaxed">
                                                                        <span class="text-slate-400 dark:text-zinc-500">{{
                                                                            $permission->is_sick ? 'Catatan:' : 'Keperluan:'
                                                                            }}</span>
                                                                        {{ $permission->note_necessity }}
                                                                    </p>
                                                                @endif

                                                                @if ($permission->rejection_excuse)
                                                                    <p
                                                                        class="rounded-xl border border-rose-200 bg-rose-50/70 px-2.5 py-1.5 text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300">
                                                                        <strong class="font-semibold">Alasan
                                                                            Penolakan:</strong> {{
                                                                        $permission->rejection_excuse }}
                                                                    </p>
                                                                @endif
                                                            </div>
                                                    @endif

                                                    {{-- Perpanjangan & Pelanggaran --}}
                                                    <div class="grid gap-3 sm:grid-cols-2">
                                                        {{-- Kolom Perpanjangan --}}
                                                        <div class="space-y-2">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <h5
                                                                    class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                                                                    <flux:icon.calendar-days class="size-3" />
                                                                    Perpanjangan
                                                                </h5>
                                                                <span
                                                                    class="text-[10px] font-medium text-slate-400 tabular-nums">
                                                                    {{ $extCount }}×
                                                                </span>
                                                            </div>

                                                            @forelse ($sortedExtensions as $extension)
                                                                                                        <div wire:key="history-extension-{{ $extension->id }}"
                                                                                                            class="rounded-xl border border-indigo-100/80 bg-indigo-50/40 p-2.5 space-y-1 text-[11px] dark:border-indigo-900/40 dark:bg-indigo-950/20">
                                                                                                            <div
                                                                                                                class="flex items-center justify-between gap-2">
                                                                                                                <span
                                                                                                                    class="font-semibold text-indigo-700 dark:text-indigo-300">
                                                                                                                    Ke-{{ $extension->renewal_cycle }}
                                                                                                                </span>
                                                                                                                <div class="flex items-center gap-1.5">
                                                                                                                    @if ($extension->is_due)
                                                                                                                        <flux:badge size="sm"
                                                                                                                            color="rose">Telat</flux:badge>
                                                                                                                    @endif
                                                                                                                    <span
                                                                                                                        class="text-[10px] capitalize text-slate-400">
                                                                                                                        {{ $extension->submission_method }}
                                                                                                                    </span>
                                                                                                                </div>
                                                                                                            </div>

                                                                                                            <div
                                                                                                                class="flex flex-wrap items-center gap-1 tabular-nums text-slate-800 dark:text-zinc-200">
                                                                                                                <span class="text-slate-400 line-through">
                                                                                                                    {{
                                                                                                                    $extension->last_previous_permission_date?->format('d/m/Y')
                                                                ?? '—' }}
                                                                                                                </span>
                                                                                                                <flux:icon.arrow-right
                                                                                                                    class="size-3 text-slate-400" />
                                                                                                                <span class="font-semibold">
                                                                                                                    {{
                                                                                                                    $extension->last_new_permission_date?->format('d/m/Y')
                                                                ?? '—' }}
                                                                                                                </span>
                                                                                                            </div>

                                                                                                            @if ($extension->reason)
                                                                                                                <p
                                                                                                                    class="text-[10.5px] leading-relaxed text-slate-600 dark:text-zinc-300">
                                                                                                                    {{ $extension->reason }}
                                                                                                                </p>
                                                                                                            @endif

                                                                                                            @if ($extension->attachment)
                                                                                                                <a
                                                                                                                    href="{{ Storage::url($extension->attachment) }}"
                                                                                                                    target="_blank" rel="noopener"
                                                                                                                    class="inline-flex items-center gap-1 pt-0.5 text-[10px] font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                                                                                                    <flux:icon.photo class="size-3" />
                                                                                                                    Lihat Bukti
                                                                                                                </a>
                                                                                                            @endif
                                                                                                        </div>
                                                            @empty
                                                                <div
                                                                    class="rounded-xl border border-dashed border-slate-200 bg-slate-50/50 px-3 py-2.5 text-[11px] text-slate-400 dark:border-zinc-700/70 dark:bg-zinc-900/30 dark:text-zinc-500">
                                                                    Tidak ada perpanjangan.
                                                                </div>
                                                            @endforelse
                                                        </div>

                                                        {{-- Kolom Pelanggaran --}}
                                                        <div class="space-y-2">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <h5
                                                                    class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wider text-rose-600 dark:text-rose-400">
                                                                    <flux:icon.exclamation-triangle class="size-3" />
                                                                    Pelanggaran
                                                                </h5>
                                                                <span
                                                                    class="text-[10px] font-medium text-slate-400 tabular-nums">
                                                                    {{ $vioCount }}×
                                                                </span>
                                                            </div>

                                                            @forelse ($sortedViolations as $violation)
                                                                <div wire:key="history-violation-{{ $violation->id }}"
                                                                    class="rounded-xl border border-rose-100/80 bg-rose-50/40 p-2.5 space-y-1 text-[11px] dark:border-rose-900/40 dark:bg-rose-950/20">
                                                                    <div class="flex items-start justify-between gap-2">
                                                                        <div class="min-w-0">
                                                                            <div
                                                                                class="font-semibold text-slate-800 dark:text-zinc-100">
                                                                                {{ $violation->violation_type->label }}
                                                                            </div>
                                                                            <div
                                                                                class="mt-0.5 text-[10.5px] tabular-nums text-slate-500 dark:text-zinc-400">
                                                                                {{ $violation->day_count ?? 0 }} hari
                                                                            </div>
                                                                        </div>

                                                                        @if (!$violation->is_verified)
                                                                            <flux:badge size="sm" color="amber"
                                                                                class="shrink-0">Belum
                                                                                diverifikasi</flux:badge>
                                                                        @elseif ($violation->is_exemption)
                                                                            <flux:badge size="sm" color="sky"
                                                                                class="shrink-0">Dispensasi</flux:badge>
                                                                        @else
                                                                            <flux:badge size="sm" color="emerald"
                                                                                class="shrink-0">Selesai</flux:badge>
                                                                        @endif
                                                                    </div>

                                                                    @if (
                                                                            $violation->is_exemption &&
                                                                                                                                                 $violation->exemption_excuse
                                                                        )
                                                                            <p
                                                                                class="text-[10.5px] leading-relaxed text-sky-700 dark:text-sky-300">
                                                                                Dispensasi: {{ $violation->exemption_excuse
                                                                                }}
                                                                            </p>
                                                                    @endif
                                                                </div>
                                                            @empty
                                                                <div
                                                                    class="rounded-xl border border-dashed border-slate-200 bg-slate-50/50 px-3 py-2.5 text-[11px] text-slate-400 dark:border-zinc-700/70 dark:bg-zinc-900/30 dark:text-zinc-500">
                                                                    Tidak ada pelanggaran.
                                                                </div>
                                                            @endforelse
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </section>
                                    @endforeach
                                </div>
                            @else
                                <div
                                    class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 px-4 py-10 text-center dark:border-zinc-700 dark:bg-zinc-800/30">
                                    <div
                                        class="mx-auto mb-2.5 flex size-10 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-zinc-800 dark:text-zinc-500">
                                        <flux:icon.document-text class="size-5" />
                                    </div>
                                    <p class="text-xs font-semibold text-slate-700 dark:text-zinc-200">
                                        Belum ada riwayat perizinan
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-slate-500 dark:text-zinc-400">
                                        Santri ini tidak memiliki catatan perizinan dalam satu tahun terakhir.
                                    </p>
                                </div>
                            @endif
                        @else
                            <div class="py-10 text-center text-xs text-slate-500 dark:text-zinc-400">
                                Data santri tidak ditemukan.
                            </div>
                        @endif
                    </div>
                </div>

                {{-- FOOTER --}}
                <div class="shrink-0 flex items-center justify-end gap-2
                            px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700
                            bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" @click="show = false"
                        class="cursor-pointer px-4 py-1.5 text-[11px] font-medium rounded-full
                               text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800
                               border border-slate-300 dark:border-zinc-600
                               hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>