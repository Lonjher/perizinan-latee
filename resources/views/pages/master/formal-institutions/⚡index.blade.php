<?php

use App\Models\FormalInstitution;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Lembaga Formal')]
    class extends Component {
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[On('formal-institution-saved')]
    public function refreshList(): void
    {
        unset($this->institutions);
        unset($this->totalInstitutions);
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $institution = FormalInstitution::query()->findOrFail($id);
        $institution->delete();

        Flux::toast(text: 'Lembaga formal berhasil dihapus.', variant: 'success');
        unset($this->institutions);
        unset($this->totalInstitutions);
    }

    #[Computed]
    public function totalInstitutions(): int
    {
        return FormalInstitution::query()->count();
    }

    #[Computed]
    public function institutions(): LengthAwarePaginator
    {
        return FormalInstitution::query()
            ->withCount('classes')
            ->when($this->search !== '', function ($query): void {
                $query->where('name', 'like', '%' . $this->search . '%')
                    ->orWhere('slug', 'like', '%' . $this->search . '%');
            })
            ->orderBy('name')
            ->paginate(10);
    }
};
?>

<div class="space-y-5">
    {{-- ══════════ MODERN PAGE HEADER ══════════ --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        {{-- Aksen dekoratif halus --}}
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-sky-400/15 blur-2xl dark:bg-sky-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-sky-600 text-white shadow-md shadow-sky-500/20">
                    <flux:icon.building-library class="size-5" />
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
                            {{ $this->totalInstitutions }} terdaftar
                        </span>
                    </div>

                    <h2
                        class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Lembaga Formal
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola daftar lembaga pendidikan formal sebagai induk data kelas dan surat izin santri.
                    </p>
                </div>
            </div>
        </div>
    </header>

    {{-- Toolbar Pencarian --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                placeholder="Cari lembaga formal..." size="sm" />
        </div>

        @if ($search !== '')
            <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="$set('search', '')">
                Reset Pencarian
            </flux:button>
        @endif
        @role('admin')
            <div class="shrink-0">
                <flux:button variant="primary" size="sm" x-data
                    class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20"
                    x-on:click="$dispatch('open-create-formal-institution')">
                    Tambah Lembaga
                </flux:button>
            </div>
        @endrole
    </div>

    {{-- Table Card --}}
    <div
        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead
                    class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="w-12 px-4 py-3 font-semibold text-center">No</th>
                        <th class="px-4 py-3 font-semibold">Nama Lembaga</th>
                        <th class="px-4 py-3 font-semibold">Slug</th>
                        <th class="px-4 py-3 font-semibold">Jumlah Kelas</th>
                        <th class="px-4 py-3 font-semibold">Keterangan</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->institutions as $institution)
                        <tr wire:key="inst-{{ $institution->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400">
                                {{ ($this->institutions->firstItem() ?? 1) + $loop->index }}
                            </td>
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">
                                {{ $institution->name }}
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $institution->slug }}
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" color="sky">{{ $institution->classes_count }} kelas</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $institution->description ?? '—' }}
                            </td>
                            <td class="px-2 sm:px-3 py-2 text-right">
                                @role('admin')
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal"
                                            class="!p-1 rounded-full text-slate-400
                                                hover:bg-slate-100 hover:text-slate-600
                                                dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300
                                                hover:scale-110 active:scale-95
                                                opacity-70 group-hover:opacity-100 transition-all duration-150" />

                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" x-data
                                                x-on:click="$dispatch('open-edit-formal-institution', { id: {{ $institution->id }} })">
                                                Ubah
                                            </flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item variant="danger" icon="trash"
                                                wire:click="delete({{ $institution->id }})"
                                                wire:confirm="Hapus lembaga '{{ $institution->name }}'?">
                                                Hapus
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endrole
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data lembaga formal.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->institutions->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->institutions->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Create/Edit --}}
    <livewire:master.formal-institutions.create />
    <livewire:master.formal-institutions.edit />
</div>