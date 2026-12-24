<?php

use App\Models\Area;
use App\Models\Santri;
use App\Models\SantriImport;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Santri')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $areaFilter = '';

    public string $statusFilter = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedAreaFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    #[On('santri-saved')]
    #[On('santri-imported')]
    public function refreshList(): void
    {
        unset($this->santris);
        unset($this->totalSantris);
    }

    public function delete(int $id): void
    {
        $santri = Santri::query()->findOrFail($id);
        $santri->delete();

        Flux::toast(text: 'Data santri berhasil dihapus.', variant: 'success');
        unset($this->santris);
        unset($this->totalSantris);
    }

    #[Computed]
    public function totalSantris(): int
    {
        return Santri::query()->count();
    }

    #[Computed]
    public function areas(): Collection
    {
        return Area::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function santris(): LengthAwarePaginator
    {
        return Santri::query()
            ->with(['area:id,name', 'formalInstitutionClass:id,name,formal_institution_id'])
            ->when($this->areaFilter !== '', function ($query): void {
                $query->where('area_id', $this->areaFilter);
            })
            ->when($this->statusFilter !== '', function ($query): void {
                $query->where('status', $this->statusFilter === '1');
            })
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('nis', 'like', '%' . $this->search . '%')
                        ->orWhere('parent_name', 'like', '%' . $this->search . '%');
                });
            })
            ->orderBy('name')
            ->paginate(10);
    }

    #[On('santri-import-started')]
    public function refreshActiveImport(): void
    {
        unset($this->activeImport);
    }

    #[Computed]
    public function activeImport(): ?SantriImport
    {
        return SantriImport::query()
            ->whereIn('status', ['pending', 'processing'])
            ->latest()
            ->first();
    }
};
?>

<div class="space-y-5">
    {{-- ══════════ MODERN PAGE HEADER ══════════ --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-sky-400/15 blur-2xl dark:bg-sky-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-sky-600 text-white shadow-md shadow-sky-500/20">
                    <flux:icon.academic-cap class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="text-[10px] font-semibold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">
                            Data Master
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-sky-500"></span>
                            {{ $this->totalSantris }} terdaftar
                        </span>
                    </div>

                    <h2
                        class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Santri
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola biodata santri, penempatan asrama/kamar, kelas, dan kontak wali.
                    </p>
                </div>
            </div>
        </div>
    </header>

    @if ($this->activeImport)
        <div wire:poll.3s="refreshActiveImport"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-sky-200 bg-sky-50/80 px-4 py-3 text-xs text-sky-900 shadow-sm dark:border-sky-900/60 dark:bg-sky-950/40 dark:text-sky-200">
            <div class="flex items-center gap-2.5 min-w-0">
                <svg class="animate-spin size-4 shrink-0 text-sky-600 dark:text-sky-400" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                    <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                </svg>
                <div class="min-w-0">
                    <span class="font-semibold">Import santri sedang berjalan</span>
                    <span class="text-sky-700/90 dark:text-sky-300/80">
                        — {{ $this->activeImport->processed_rows }} / {{ $this->activeImport->total_rows }} baris ({{ $this->activeImport->progressPercent() }}%)
                    </span>
                </div>
            </div>

            <button type="button" x-data
                x-on:click="$dispatch('open-import-progress', { importId: {{ $this->activeImport->id }} })"
                class="shrink-0 px-3 py-1.5 rounded-full bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-medium transition cursor-pointer">
                Lihat Progres
            </button>
        </div>
    @endif

    {{-- Toolbar Pencarian & Filter --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    placeholder="Cari nama, NIS, atau wali..." size="sm" />
            </div>

            <div class="w-full sm:w-44">
                <flux:select wire:model.live="areaFilter" size="sm">
                    <flux:select.option value="">Semua Asrama</flux:select.option>
                    @foreach ($this->areas as $area)
                        <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-full sm:w-36">
                <flux:select wire:model.live="statusFilter" size="sm">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="1">Aktif</flux:select.option>
                    <flux:select.option value="0">Nonaktif</flux:select.option>
                </flux:select>
            </div>

            @if ($search !== '' || $areaFilter !== '' || $statusFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark"
                    wire:click="$set('search', ''); $set('areaFilter', ''); $set('statusFilter', '')">
                    Reset
                </flux:button>
            @endif
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <flux:button variant="outline" size="sm" icon="arrow-down-on-square" x-data
                class="w-full sm:w-auto"
                x-on:click="$dispatch('open-import-santri')">
                Import
            </flux:button>

            <flux:button variant="primary" size="sm" icon="plus" x-data
                class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20"
                x-on:click="$dispatch('open-create-santri')">
                Tambah Santri
            </flux:button>
        </div>
    </div>

    {{-- Table Card --}}
    <div
        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead
                    class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">NIS</th>
                        <th class="px-4 py-3 font-semibold">Nama Santri</th>
                        <th class="px-4 py-3 font-semibold">Kelas</th>
                        <th class="px-4 py-3 font-semibold">Asrama / Kamar</th>
                        <th class="px-4 py-3 font-semibold">Wali</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->santris as $santri)
                        <tr wire:key="santri-{{ $santri->id }}" class="group hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $santri->nis }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $santri->name }}</div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400">
                                    {{ $santri->birth_place ?? '—' }}@if($santri->birth_date), {{ $santri->birth_date->format('d/m/Y') }}@endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" color="sky">
                                    {{ $santri->formalInstitutionClass?->name ?? '—' }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $santri->area?->name ?? '—' }}
                                @if ($santri->room_number)
                                    <span class="text-slate-400">· Kamar {{ $santri->room_number }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-slate-800 dark:text-slate-200">{{ $santri->parent_name ?? '—' }}</div>
                                <div class="font-mono text-[10px] text-slate-500 dark:text-slate-400">
                                    {{ $santri->parent_phone_number ?? '—' }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($santri->status)
                                    <flux:badge size="sm" color="emerald">Aktif</flux:badge>
                                @else
                                    <flux:badge size="sm" color="zinc">Nonaktif</flux:badge>
                                @endif
                            </td>
                            <td class="px-2 sm:px-3 py-2 text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal"
                                        class="!p-1 rounded-full text-slate-400
                                            hover:bg-slate-100 hover:text-slate-600
                                            dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300
                                            hover:scale-110 active:scale-95
                                            opacity-70 group-hover:opacity-100 transition-all duration-150" />

                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" x-data
                                            x-on:click="$dispatch('open-edit-santri', { id: {{ $santri->id }} })">
                                            Ubah
                                        </flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item variant="danger" icon="trash"
                                            wire:click="delete({{ $santri->id }})"
                                            wire:confirm="Hapus data santri '{{ $santri->name }}'?">
                                            Hapus
                                        </flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data santri.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->santris->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->santris->links('vendor.pagination.tailwind') }}
            </div>
        @endif
    </div>

    {{-- Modal Create & Edit Terpisah --}}
    <livewire:master.santris.create />
    <livewire:master.santris.edit />
    <livewire:master.santris.import />
    <livewire:master.santris.import-progress />
</div>