<?php

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Services\PermissionLetterService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Surat Izin Santri')]
    class extends Component {
    use WithPagination;

    public string $search = '';

    public string $institutionFilter = '';

    public string $statusFilter = ''; // '' | 'valid' | 'revoked'

    public string $printFilter = ''; // '' | 'printed' | 'unprinted'

    // Properti modal Export (multi-sekolah dengan antrean chunk)
    public bool $showExportModal = false;

    /** @var array<int, string|int> */
    public array $exportInstitutionIds = [];

    /** @var array<int, int> */
    public array $exportQueue = [];

    public int $exportTotalQueue = 0;

    public int $exportDoneCount = 0;

    /** @var array<int, string|int> */
    public array $selectedLetterIds = [];

    public string $exportEffectiveDate = '';

    public string $exportFormat = 'pdf'; // 'pdf' | 'excel'

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedInstitutionFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPrintFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'institutionFilter', 'statusFilter', 'printFilter']);
        $this->resetPage();
    }

    #[On('letter-saved')]
    public function refreshList(): void
    {
        unset($this->letters);
        unset($this->stats);
    }

    public function generateToday(PermissionLetterService $service): void
    {
        $this->authorize('create', \App\Models\PermissionLetter::class);

        $summary = $service->issueActiveLetters();

        $variant = $summary['created'] > 0 ? 'success' : 'warning';
        $text = "{$summary['created']} surat dibuat, {$summary['skipped']} dilewati (sudah ada)"
            . ($summary['deactivated'] > 0 ? ", {$summary['deactivated']} surat lama dinonaktifkan" : '')
            . ($summary['missing_institution'] > 0 ? ", {$summary['missing_institution']} santri belum punya sekolah." : '.');

        Flux::toast(text: $text, variant: $variant);
        $this->resetPage();
        unset($this->letters);
        unset($this->stats);
    }

    public function openExportModal(): void
    {
        $this->authorize('print', \App\Models\PermissionLetter::class);

        $this->resetValidation(['exportInstitutionIds', 'exportEffectiveDate', 'exportFormat']);
        $this->exportInstitutionIds = $this->institutionFilter !== '' ? [$this->institutionFilter] : [];
        $this->exportQueue = [];
        $this->exportTotalQueue = 0;
        $this->exportDoneCount = 0;
        $this->exportEffectiveDate = now()->toDateString();
        $this->exportFormat = 'pdf';
        $this->showExportModal = true;
        unset($this->exportMatchingCount);
        unset($this->exportCountsByInstitution);
    }

    public function toggleAllExportInstitutions(): void
    {
        $allIds = $this->institutions->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->exportInstitutionIds = count($this->exportInstitutionIds) === count($allIds)
            ? []
            : $allIds;
    }

    #[Computed]
    public function exportCountsByInstitution(): array
    {
        if ($this->exportEffectiveDate === '') {
            return [];
        }

        return app(PermissionLetterService::class)->queryActiveLettersForDate($this->exportEffectiveDate)
            ->selectRaw('formal_institution_id, COUNT(*) as total')
            ->groupBy('formal_institution_id')
            ->pluck('total', 'formal_institution_id')
            ->all();
    }

    #[Computed]
    public function exportMatchingCount(): int
    {
        if (empty($this->exportInstitutionIds) || $this->exportEffectiveDate === '') {
            return 0;
        }

        return app(PermissionLetterService::class)->queryActiveLettersForDate($this->exportEffectiveDate)
            ->whereIn('formal_institution_id', $this->exportInstitutionIds)
            ->count();
    }

    public function startExport(PermissionLetterService $service)
    {
        $this->authorize('print', \App\Models\PermissionLetter::class);

        $this->validate([
            'exportInstitutionIds' => ['required', 'array', 'min:1'],
            'exportInstitutionIds.*' => ['integer', 'exists:formal_institutions,id'],
            'exportEffectiveDate' => ['required', 'date'],
            'exportFormat' => ['required', 'in:pdf,excel'],
        ], [
            'exportInstitutionIds.required' => 'Pilih minimal satu sekolah formal.',
            'exportInstitutionIds.min' => 'Pilih minimal satu sekolah formal.',
        ]);

        // Hanya antrekan sekolah yang benar-benar punya surat valid pada tanggal tersebut
        $this->exportQueue = app(PermissionLetterService::class)->queryActiveLettersForDate($this->exportEffectiveDate)
            ->whereIn('formal_institution_id', $this->exportInstitutionIds)
            ->distinct()
            ->pluck('formal_institution_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (empty($this->exportQueue)) {
            $this->addError('exportInstitutionIds', 'Tidak ada surat izin valid untuk sekolah dan tanggal yang dipilih.');
            return null;
        }

        $this->exportTotalQueue = count($this->exportQueue);
        $this->exportDoneCount = 0;

        return $this->processNextExport($service);
    }

    public function processNextExport(PermissionLetterService $service)
    {
        $this->authorize('print', \App\Models\PermissionLetter::class);

        if (empty($this->exportQueue)) {
            $this->showExportModal = false;
            unset($this->letters);
            unset($this->stats);
            Flux::toast(text: "{$this->exportDoneCount} file berhasil diunduh.", variant: 'success');
            return null;
        }

        $institutionId = (int) array_shift($this->exportQueue);
        $this->exportDoneCount++;

        $response = $this->exportFormat === 'pdf'
            ? $service->exportPdf($institutionId, $this->exportEffectiveDate)
            : $service->exportExcel($institutionId, $this->exportEffectiveDate);

        if (! empty($this->exportQueue)) {
            $this->dispatch('trigger-next-export');
        } else {
            $this->showExportModal = false;
            unset($this->letters);
            unset($this->stats);
            Flux::toast(text: "{$this->exportDoneCount} file berhasil diunduh.", variant: 'success');
        }

        return $response;
    }

    public function delete(int $id): void
    {
        $letter = PermissionLetter::query()->findOrFail($id);
        $this->authorize('delete', $letter);
        $letter->delete();

        Flux::toast(text: 'Data surat izin berhasil dihapus.', variant: 'success');
        unset($this->letters);
        unset($this->stats);
    }

    public function exportSelected(string $format, PermissionLetterService $service)
    {
        $this->authorize('print', \App\Models\PermissionLetter::class);

        if (empty($this->selectedLetterIds)) {
            Flux::toast(text: 'Pilih minimal satu surat izin terlebih dahulu.', variant: 'warning');

            return null;
        }

        $response = $format === 'excel'
            ? $service->exportSelectedExcel($this->selectedLetterIds)
            : $service->exportSelectedPdf($this->selectedLetterIds);

        if (! $response) {
            Flux::toast(text: 'Tidak ada surat izin aktif yang valid dari pilihan Anda.', variant: 'warning');

            return null;
        }

        $this->selectedLetterIds = [];
        unset($this->letters);
        unset($this->stats);

        return $response;
    }

    public function clearSelection(): void
    {
        $this->selectedLetterIds = [];
    }

    #[Computed]
    public function institutions(): Collection
    {
        return FormalInstitution::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function stats(): array
    {
        $base = PermissionLetter::query();

        return [
            'total' => (clone $base)->count(),
            'valid' => (clone $base)->where('status', true)->count(),
            'revoked' => (clone $base)->where('status', false)->count(),
            'printed' => (clone $base)->where('print_count', '>', 0)->count(),
        ];
    }

    #[Computed]
    public function letters(): LengthAwarePaginator
    {
        return PermissionLetter::query()
            ->with([
                'formalInstitution:id,name',
                'permission:id,santri_id,is_sick,is_home,start_date,last_date,effective_end_date,regulation_status,permission_status,actual_finished_date,is_due',
                'permission.santri:id,name,nis,area_id,formal_institution_class_id',
                'permission.santri.area:id,name',
                'permission.santri.formalInstitutionClass:id,name',
            ])
            ->when($this->search !== '', function ($query): void {
                $keyword = '%' . trim($this->search) . '%';
                $query->where(function ($sub) use ($keyword): void {
                    $sub->where('verification_token', 'like', $keyword)
                        ->orWhereHas('permission.santri', function ($q) use ($keyword): void {
                            $q->where('name', 'like', $keyword)
                                ->orWhere('nis', 'like', $keyword);
                        });
                });
            })
            ->when($this->institutionFilter !== '', fn ($q) => $q->where('formal_institution_id', $this->institutionFilter))
            ->when($this->statusFilter === 'valid', fn ($q) => $q->where('status', true))
            ->when($this->statusFilter === 'revoked', fn ($q) => $q->where('status', false))
            ->when($this->printFilter === 'printed', fn ($q) => $q->where('print_count', '>', 0))
            ->when($this->printFilter === 'unprinted', fn ($q) => $q->where('print_count', 0))
            ->orderByDesc('status')
            ->orderByDesc('effective_date')
            ->latest()
            ->paginate(10);
    }
};
?>

<div class="space-y-5">
    {{-- HEADER --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-emerald-400/15 blur-2xl dark:bg-emerald-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 to-sky-600 text-white shadow-md shadow-emerald-500/20">
                    <flux:icon.document-text class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-400">
                            Layanan Santri
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            {{ $this->stats['total'] }} surat
                        </span>
                    </div>

                    <h2 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Surat Izin Santri
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola penerbitan otomatis surat izin lembaga formal, token verifikasi QR, serta export PDF/Excel (Admin & BK).
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-3 py-2 text-center dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300">{{ $this->stats['valid'] }}</div>
                    <div class="text-[10px] font-medium text-emerald-600/80 dark:text-emerald-400/80">Valid</div>
                </div>
                <div class="rounded-xl border border-rose-200/70 bg-rose-50/70 px-3 py-2 text-center dark:border-rose-900/50 dark:bg-rose-950/30">
                    <div class="text-sm font-bold text-rose-700 dark:text-rose-300">{{ $this->stats['revoked'] }}</div>
                    <div class="text-[10px] font-medium text-rose-600/80 dark:text-rose-400/80">Dicabut</div>
                </div>
                <div class="rounded-xl border border-sky-200/70 bg-sky-50/70 px-3 py-2 text-center dark:border-sky-900/50 dark:bg-sky-950/30">
                    <div class="text-sm font-bold text-sky-700 dark:text-sky-300">{{ $this->stats['printed'] }}</div>
                    <div class="text-[10px] font-medium text-sky-600/80 dark:text-sky-400/80">Dicetak</div>
                </div>
            </div>
        </div>
    </header>

    {{-- TOOLBAR --}}
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
        <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    placeholder="Cari nama, NIS, atau token QR..." size="sm" />
            </div>

            <div class="w-full sm:w-48">
                <flux:select wire:model.live="institutionFilter" size="sm">
                    <flux:select.option value="">Semua Lembaga</flux:select.option>
                    @foreach ($this->institutions as $institution)
                        <flux:select.option value="{{ $institution->id }}">{{ $institution->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-full sm:w-40">
                <flux:select wire:model.live="statusFilter" size="sm">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="valid">Valid / Aktif</flux:select.option>
                    <flux:select.option value="revoked">Dicabut</flux:select.option>
                </flux:select>
            </div>

            <div class="w-full sm:w-40">
                <flux:select wire:model.live="printFilter" size="sm">
                    <flux:select.option value="">Semua Status Cetak</flux:select.option>
                    <flux:select.option value="printed">Sudah Dicetak</flux:select.option>
                    <flux:select.option value="unprinted">Belum Dicetak</flux:select.option>
                </flux:select>
            </div>

            @if ($search !== '' || $institutionFilter !== '' || $statusFilter !== '' || $printFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                    Reset
                </flux:button>
            @endif
        </div>

        <div class="shrink-0 flex flex-wrap items-center gap-2">
            @can('create', \App\Models\PermissionLetter::class)
                @if (count($selectedLetterIds) > 0)
                    <div class="flex items-center gap-1.5 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-1 dark:border-sky-800 dark:bg-sky-950/40">
                        <span class="text-[11px] font-semibold text-sky-700 dark:text-sky-300">
                            {{ count($selectedLetterIds) }} dipilih
                        </span>
                        <flux:button variant="ghost" size="xs" icon="document-text"
                            wire:click="exportSelected('pdf')"
                            wire:loading.attr="disabled">
                            PDF
                        </flux:button>
                        <flux:button variant="ghost" size="xs" icon="table-cells"
                            wire:click="exportSelected('excel')"
                            wire:loading.attr="disabled">
                            Excel
                        </flux:button>
                        <flux:button variant="ghost" size="xs" icon="x-mark"
                            wire:click="clearSelection" />
                    </div>
                @endif

                <flux:button variant="outline" size="sm" icon="arrow-down-tray"
                    wire:click="openExportModal"
                    class="w-full sm:w-auto">
                    Export
                </flux:button>

                <flux:button variant="primary" size="sm" icon="bolt"
                    wire:click="generateToday"
                    wire:loading.attr="disabled"
                    wire:target="generateToday"
                    class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20">
                    <span wire:loading.remove wire:target="generateToday">Buat Otomatis (Hari Ini)</span>
                    <span wire:loading wire:target="generateToday">Memproses...</span>
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- TABLE --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        @can('create', \App\Models\PermissionLetter::class)
                            <th class="w-10 px-3 py-3 text-center"></th>
                        @endcan
                        <th class="w-12 px-4 py-3 font-semibold text-center">No</th>
                        <th class="px-4 py-3 font-semibold">Santri</th>
                        <th class="px-4 py-3 font-semibold">Lembaga Formal</th>
                        <th class="px-4 py-3 font-semibold">Tgl Berlaku & Cetak</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->letters as $letter)
                        @php
                            $santri = $letter->permission?->santri;
                        @endphp
                        <tr wire:key="letter-{{ $letter->id }}"
                            x-data
                            x-on:click="$dispatch('open-detail-letter', { id: {{ $letter->id }} })"
                            class="group cursor-pointer hover:bg-sky-50/50 dark:hover:bg-slate-800/50 transition-colors">

                            @can('create', \App\Models\PermissionLetter::class)
                                <td class="px-3 py-3 text-center" @click.stop>
                                    <input type="checkbox"
                                        wire:model.live="selectedLetterIds"
                                        value="{{ $letter->id }}"
                                        class="size-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-zinc-600 dark:bg-zinc-800" />
                                </td>
                            @endcan

                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->letters->firstItem() ?? 1) + $loop->index }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white group-hover:text-sky-700 dark:group-hover:text-sky-300 transition-colors">
                                    {{ $santri?->name ?? '—' }}
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 dark:text-slate-400">
                                    <span class="font-mono">{{ $santri?->nis ?? '—' }}</span>
                                    @if ($santri?->formalInstitutionClass)
                                        <span>·</span>
                                        <span>{{ $santri->formalInstitutionClass->name }}</span>
                                    @endif
                                    @if ($santri?->area)
                                        <span>·</span>
                                        <span>{{ $santri->area->name }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-800 dark:text-slate-200">
                                    {{ $letter->formalInstitution?->name ?? '—' }}
                                </div>
                                <div class="mt-0.5 font-mono text-[10px] text-slate-400 dark:text-slate-500">
                                    Token: {{ \Illuminate\Support\Str::limit($letter->verification_token, 14, '…') }}
                                </div>
                            </td>

                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                <div class="font-medium">
                                    {{ $letter->effective_date?->format('d/m/Y') ?? '—' }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">
                                    @if ($letter->print_count > 0)
                                        Dicetak {{ $letter->print_count }}×
                                        @if ($letter->last_printed_at)
                                            · {{ $letter->last_printed_at->format('d/m/Y H:i') }}
                                        @endif
                                    @else
                                        Belum dicetak
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                @if ($letter->isCurrentlyValid())
                                    <flux:badge size="sm" color="emerald">Valid</flux:badge>
                                @elseif ($letter->status)
                                    <flux:badge size="sm" color="amber">Nonaktif (Izin Berakhir)</flux:badge>
                                @else
                                    <flux:badge size="sm" color="rose">Dicabut</flux:badge>
                                @endif
                            </td>

                            <td class="px-2 sm:px-3 py-2 text-right" @click.stop>
                                @canany(['update', 'delete'], $letter)
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" class="!p-1 rounded-full text-slate-400
                                                        hover:bg-slate-100 hover:text-slate-600
                                                        dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300
                                                        hover:scale-110 active:scale-95
                                                        opacity-70 group-hover:opacity-100 transition-all duration-150" />

                                        <flux:menu>
                                            @can('update', $letter)
                                                <flux:menu.item icon="pencil-square" x-data
                                                    x-on:click="$dispatch('open-edit-letter', { id: {{ $letter->id }} })">
                                                    Ubah
                                                </flux:menu.item>
                                            @endcan

                                            @can('delete', $letter)
                                                <flux:menu.separator />

                                                <flux:menu.item variant="danger" icon="trash"
                                                    wire:click="delete({{ $letter->id }})"
                                                    wire:confirm="Hapus surat izin milik '{{ $santri?->name }}'?">
                                                    Hapus
                                                </flux:menu.item>
                                            @endcan
                                        </flux:menu>
                                    </flux:dropdown>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endcanany
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()?->can('create', \App\Models\PermissionLetter::class) ? 7 : 6 }}"
                                class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data surat izin santri.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->letters->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->letters->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Export (Multi-Sekolah + Antrean) --}}
    <div x-data x-on:trigger-next-export.window="setTimeout(() => $wire.processNextExport(), 600)">
        <flux:modal wire:model="showExportModal" class="w-full max-w-md !p-0 overflow-hidden rounded-3xl">
            <div class="bg-gradient-to-r from-emerald-600 to-sky-500 px-4 py-2.5">
                <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                        <flux:icon.arrow-down-tray class="size-3.5 text-white" />
                    </div>
                    <div>
                        <h3 class="text-[12.5px] font-semibold text-white leading-tight">Export Surat Izin</h3>
                        <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Pilih satu atau beberapa sekolah formal</p>
                    </div>
                </div>
            </div>

            <form wire:submit="startExport">
                <div class="px-4 sm:px-5 py-3.5 space-y-3.5 text-xs">
                    <flux:input type="date" wire:model.live="exportEffectiveDate" label="Tanggal Berlaku Surat" required size="sm" />

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-medium text-slate-700 dark:text-zinc-300">
                                Sekolah Formal
                                <span class="text-slate-400 font-normal">({{ count($exportInstitutionIds) }} dipilih)</span>
                            </label>
                            <button type="button" wire:click="toggleAllExportInstitutions"
                                class="text-[10px] font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                {{ count($exportInstitutionIds) === $this->institutions->count() && $this->institutions->isNotEmpty() ? 'Hapus Semua' : 'Pilih Semua' }}
                            </button>
                        </div>

                        <div class="max-h-44 overflow-y-auto rounded-xl border border-slate-200 dark:border-zinc-700 divide-y divide-slate-100 dark:divide-zinc-800">
                            @foreach ($this->institutions as $institution)
                                @php
                                    $countForSchool = (int) ($this->exportCountsByInstitution[$institution->id] ?? 0);
                                @endphp
                                <label wire:key="export-inst-{{ $institution->id }}"
                                    class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 hover:bg-slate-50 dark:hover:bg-zinc-800/60 transition">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox"
                                            wire:model.live="exportInstitutionIds"
                                            value="{{ $institution->id }}"
                                            class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-zinc-600 dark:bg-zinc-800" />
                                        <span class="truncate text-slate-800 dark:text-zinc-200">
                                            {{ $institution->name }}
                                        </span>
                                    </div>
                                    <flux:badge size="sm" :color="$countForSchool > 0 ? 'sky' : 'zinc'" class="shrink-0">
                                        {{ $countForSchool }}
                                    </flux:badge>
                                </label>
                            @endforeach
                        </div>

                        @error('exportInstitutionIds')
                            <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-700 dark:text-zinc-300">Format Export</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 transition {{ $exportFormat === 'pdf' ? 'border-rose-400 bg-rose-50/70 dark:border-rose-700 dark:bg-rose-950/30' : 'border-slate-200 dark:border-zinc-700' }}">
                                <input type="radio" wire:model.live="exportFormat" value="pdf" class="sr-only" />
                                <flux:icon.document-text class="size-4 text-rose-600 dark:text-rose-400 shrink-0" />
                                <div>
                                    <div class="font-semibold text-slate-900 dark:text-white">PDF</div>
                                    <div class="text-[10px] text-slate-500 dark:text-zinc-400">1 hal / santri</div>
                                </div>
                            </label>

                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 transition {{ $exportFormat === 'excel' ? 'border-emerald-400 bg-emerald-50/70 dark:border-emerald-700 dark:bg-emerald-950/30' : 'border-slate-200 dark:border-zinc-700' }}">
                                <input type="radio" wire:model.live="exportFormat" value="excel" class="sr-only" />
                                <flux:icon.table-cells class="size-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                                <div>
                                    <div class="font-semibold text-slate-900 dark:text-white">Excel</div>
                                    <div class="text-[10px] text-slate-500 dark:text-zinc-400">1 baris / santri</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    @if (!empty($exportInstitutionIds) && $exportEffectiveDate !== '')
                        <div class="rounded-xl border px-3 py-2 text-[11px] {{ $this->exportMatchingCount > 0 ? 'border-sky-200 bg-sky-50/70 text-sky-800 dark:border-sky-900/50 dark:bg-sky-950/30 dark:text-sky-200' : 'border-amber-200 bg-amber-50/70 text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200' }}">
                            @if ($this->exportMatchingCount > 0)
                                Ditemukan <strong>{{ $this->exportMatchingCount }} surat izin valid</strong>
                                @if (count($exportInstitutionIds) > 1)
                                    dari <strong>{{ count($exportInstitutionIds) }} sekolah</strong> — akan diunduh berurutan (1 file per sekolah).
                                @else
                                    ({{ $exportFormat === 'pdf' ? $this->exportMatchingCount . ' halaman PDF' : $this->exportMatchingCount . ' baris Excel' }}).
                                @endif
                            @else
                                Belum ada surat izin valid untuk sekolah dan tanggal yang dipilih.
                            @endif
                        </div>
                    @endif

                    @if ($exportTotalQueue > 0 && !empty($exportQueue))
                        <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2 text-[11px] text-sky-800 dark:border-sky-900/50 dark:bg-sky-950/30 dark:text-sky-200">
                            Mengunduh file <strong>{{ $exportDoneCount }}</strong> dari <strong>{{ $exportTotalQueue }}</strong> sekolah...
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" wire:click="$set('showExportModal', false)"
                        class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                        Batal
                    </button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="startExport,processNextExport"
                        class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60 transition">
                        <flux:icon.arrow-down-tray class="size-3.5" />
                        <span wire:loading.remove wire:target="startExport,processNextExport">Export {{ strtoupper($exportFormat) }}</span>
                        <span wire:loading wire:target="startExport,processNextExport">Memproses...</span>
                    </button>
                </div>
            </form>
        </flux:modal>
    </div>

    <livewire:permission-letters.edit />
    <livewire:permission-letters.detail />
</div>