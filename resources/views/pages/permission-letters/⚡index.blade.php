<?php

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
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

    public function resetFilters(): void
    {
        $this->reset(['search', 'institutionFilter', 'statusFilter']);
        $this->resetPage();
    }

    #[On('letter-saved')]
    public function refreshList(): void
    {
        unset($this->letters);
        unset($this->stats);
    }

    public function delete(int $id): void
    {
        $letter = PermissionLetter::query()->findOrFail($id);
        $letter->delete();

        Flux::toast(text: 'Data surat izin berhasil dihapus.', variant: 'success');
        unset($this->letters);
        unset($this->stats);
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
                'permission:id,santri_id,is_sick,is_home,start_date,last_date',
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
            ->latest()
            ->paginate(10);
    }

    public function generateToday(\App\Services\PermissionLetterService $service): void
    {
        $summary = $service->issueActiveLetters();

        $variant = $summary['created'] > 0 ? 'success' : 'warning';
        $text = "{$summary['created']} surat dibuat, {$summary['skipped']} dilewati (sudah ada)"
            . ($summary['missing_institution'] > 0 ? ", {$summary['missing_institution']} santri belum punya sekolah." : '.');

        Flux::toast(text: $text, variant: $variant);
        unset($this->letters);
        unset($this->stats);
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
                        Kelola penerbitan surat izin lembaga formal, token verifikasi QR, serta riwayat cetak (Admin & BK).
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

            @if ($search !== '' || $institutionFilter !== '' || $statusFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                    Reset
                </flux:button>
            @endif
        </div>

        <div class="shrink-0">
            <div class="shrink-0 flex flex-wrap items-center gap-2">
                <flux:button variant="primary" size="sm" icon="bolt"
                    wire:click="generateToday"
                    wire:loading.attr="disabled"
                    wire:target="generateToday"
                    class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20">
                    <span wire:loading.remove wire:target="generateToday">Buat Otomatis (Hari Ini)</span>
                    <span wire:loading wire:target="generateToday">Memproses...</span>
                </flux:button>
            </div>
        </div>
    </div>

    {{-- TABLE --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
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
                                @if ($letter->status)
                                    <flux:badge size="sm" color="emerald">Valid</flux:badge>
                                @else
                                    <flux:badge size="sm" color="rose">Dicabut</flux:badge>
                                @endif
                            </td>

                            <td class="px-2 sm:px-3 py-2 text-right" @click.stop>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" class="!p-1 rounded-full text-slate-400
                                                    hover:bg-slate-100 hover:text-slate-600
                                                    dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300
                                                    hover:scale-110 active:scale-95
                                                    opacity-70 group-hover:opacity-100 transition-all duration-150" />

                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" x-data
                                            x-on:click="$dispatch('open-edit-letter', { id: {{ $letter->id }} })">
                                            Ubah
                                        </flux:menu.item>

                                        <flux:menu.separator />

                                        <flux:menu.item variant="danger" icon="trash"
                                            wire:click="delete({{ $letter->id }})"
                                            wire:confirm="Hapus surat izin milik '{{ $santri?->name }}'?">
                                            Hapus
                                        </flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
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

    <livewire:permission-letters.edit />
    <livewire:permission-letters.detail />
</div>