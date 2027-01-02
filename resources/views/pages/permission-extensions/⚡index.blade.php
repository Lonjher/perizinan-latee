<?php

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Perpanjangan Izin Santri')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $dueFilter = ''; // '' | 'due' | 'active'

        public string $methodFilter = '';

        public bool $showDetailModal = false;

        public ?int $selectedPermissionId = null;

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedDueFilter(): void
        {
            $this->resetPage();
        }

        public function updatedMethodFilter(): void
        {
            $this->resetPage();
        }

        public function resetFilters(): void
        {
            $this->reset(['search', 'dueFilter', 'methodFilter']);
            $this->resetPage();
        }

        #[On('extension-saved')]
        #[On('permission-saved')]
        public function refreshList(): void
        {
            unset($this->permissions);
            unset($this->selectedPermission);
            unset($this->stats);
        }

        public function delete(int $id): void
        {
            $extension = PermissionExtension::query()->findOrFail($id);
            $this->authorize('delete', $extension);
            $extension->delete();

            Flux::toast(text: 'Data perpanjangan izin berhasil dihapus.', variant: 'success');
            unset($this->permissions);
            unset($this->selectedPermission);
            unset($this->stats);
        }

        public function openDetailModal(int $id): void
        {
            $this->selectedPermissionId = $id;
            $this->showDetailModal = true;
            unset($this->selectedPermission);
        }

        private function applyActivePermissionScope(Builder $query): void
        {
            $query
                ->where('permission_status', false)
                ->whereNull('actual_finished_date')
                ->where('regulation_status', RegulationStatus::AKTIF()->value);
        }

        #[Computed]
        public function selectedPermission(): ?SantriPermission
        {
            if (! $this->selectedPermissionId) {
                return null;
            }

            return SantriPermission::query()
                ->with([
                    'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                    'santri.area:id,name',
                    'santri.formalInstitutionClass:id,name',
                    'extensions.violations',
                ])
                ->tap(fn (Builder $query) => $this->applyActivePermissionScope($query))
                ->find($this->selectedPermissionId);
        }

        private function applyExtensionFilters(Builder $query): void
        {
            $query
                ->when($this->dueFilter === 'due', fn ($q) => $q->where('is_due', true))
                ->when($this->dueFilter === 'active', fn ($q) => $q->where('is_due', false))
                ->when($this->methodFilter !== '', fn ($q) => $q->where('submission_method', $this->methodFilter));
        }

        #[Computed]
        public function stats(): array
        {
            $base = PermissionExtension::query()
                ->whereHas('permission', fn (Builder $query) => $this->applyActivePermissionScope($query));

            return [
                'total' => (clone $base)->count(),
                'active' => (clone $base)->where('is_due', false)->count(),
                'due' => (clone $base)->where('is_due', true)->count(),
            ];
        }

        #[Computed]
        public function permissions(): LengthAwarePaginator
        {
            return SantriPermission::query()
                ->with([
                    'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                    'santri.area:id,name',
                    'santri.formalInstitutionClass:id,name',
                    'extensions',
                ])
                ->tap(fn (Builder $query) => $this->applyActivePermissionScope($query))
                ->whereHas('extensions', fn ($query) => $this->applyExtensionFilters($query))
                ->when($this->search !== '', function ($query): void {
                    $keyword = '%'.trim($this->search).'%';
                    $query->where(function ($sub) use ($keyword): void {
                        $sub->whereHas('santri', function ($q) use ($keyword): void {
                            $q->where('name', 'like', $keyword)
                                ->orWhere('nis', 'like', $keyword);
                        })
                            ->orWhereHas('extensions', function ($q) use ($keyword): void {
                                $q->where('applicant_name', 'like', $keyword)
                                    ->orWhere('reason', 'like', $keyword);
                            });
                    });
                })
                ->orderByDesc(PermissionExtension::query()
                    ->select('created_at')
                    ->whereColumn('santri_permission_id', 'santri_permissions.id')
                    ->latest()
                    ->limit(1))
                ->paginate(10);
        }
    };
?>

<div class="space-y-5">
    {{-- HEADER --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-indigo-400/15 blur-2xl dark:bg-indigo-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-sky-600 text-white shadow-md shadow-indigo-500/20">
                    <flux:icon.calendar-days class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] text-indigo-600 dark:text-indigo-400">
                            Layanan Santri
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-indigo-500"></span>
                            {{ $this->stats['total'] }} perpanjangan
                        </span>
                    </div>

                    <h2 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Perpanjangan Izin Santri
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola riwayat perpanjangan batas izin santri oleh Admin maupun Kamtib.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 text-center dark:border-slate-700 dark:bg-slate-800/50">
                    <div class="text-sm font-bold text-slate-800 dark:text-white">{{ $this->stats['total'] }}</div>
                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Total</div>
                </div>
                <div class="rounded-xl border border-sky-200/70 bg-sky-50/70 px-3 py-2 text-center dark:border-sky-900/50 dark:bg-sky-950/30">
                    <div class="text-sm font-bold text-sky-700 dark:text-sky-300">{{ $this->stats['active'] }}</div>
                    <div class="text-[10px] font-medium text-sky-600/80 dark:text-sky-400/80">Aktif</div>
                </div>
                <div class="rounded-xl border border-rose-200/70 bg-rose-50/70 px-3 py-2 text-center dark:border-rose-900/50 dark:bg-rose-950/30">
                    <div class="text-sm font-bold text-rose-700 dark:text-rose-300">{{ $this->stats['due'] }}</div>
                    <div class="text-[10px] font-medium text-rose-600/80 dark:text-rose-400/80">Jatuh Tempo</div>
                </div>
            </div>
        </div>
    </header>

    {{-- TOOLBAR --}}
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
        <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    placeholder="Cari nama, NIS, pemohon, alasan..." size="sm" />
            </div>

            <div class="w-full sm:w-40">
                <flux:select wire:model.live="dueFilter" size="sm">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="active">Aktif</flux:select.option>
                    <flux:select.option value="due">Jatuh Tempo</flux:select.option>
                </flux:select>
            </div>

            <div class="w-full sm:w-44">
                <flux:select wire:model.live="methodFilter" size="sm">
                    <flux:select.option value="">Semua Metode</flux:select.option>
                    <flux:select.option value="langsung">Langsung</flux:select.option>
                    <flux:select.option value="whatsapp">WhatsApp</flux:select.option>
                    <flux:select.option value="telepon">Telepon</flux:select.option>
                </flux:select>
            </div>

            @if ($search !== '' || $dueFilter !== '' || $methodFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                    Reset
                </flux:button>
            @endif
        </div>

        @can('create', \App\Models\PermissionExtension::class)
            <div class="shrink-0">
                <flux:button variant="primary" size="sm" icon="plus" x-data
                    class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20"
                    x-on:click="$dispatch('open-create-extension')">
                    Tambah Perpanjangan
                </flux:button>
            </div>
        @endcan
    </div>

    {{-- TABLE --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="w-12 px-4 py-3 font-semibold text-center">No</th>
                        <th class="px-4 py-3 font-semibold">Santri / Perizinan</th>
                        <th class="px-4 py-3 font-semibold">Riwayat Perpanjangan</th>
                        <th class="px-4 py-3 font-semibold">Perpanjangan Terakhir</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->permissions as $permission)
                        @php
                            $santri = $permission->santri;
                            $latestExtension = $permission->extensions->sortByDesc('renewal_cycle')->first();
                        @endphp
                        <tr wire:key="permission-extensions-{{ $permission->id }}"
                            wire:click="openDetailModal({{ $permission->id }})"
                            class="group cursor-pointer hover:bg-sky-50/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->permissions->firstItem() ?? 1) + $loop->index }}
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
                                <div class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">
                                    Izin {{ $permission->start_date?->format('d/m/Y') ?? '—' }} s.d.
                                    {{ ($permission->effective_end_date ?? $permission->last_date)?->format('d/m/Y') ?? '—' }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" color="indigo">{{ $permission->extensions->count() }} perpanjangan</flux:badge>
                            </td>
                            <td class="px-4 py-3">
                                @if ($latestExtension)
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <flux:badge size="sm" color="indigo">Ke-{{ $latestExtension->renewal_cycle }}</flux:badge>
                                        <span class="text-slate-400 line-through">
                                            {{ $latestExtension->last_previous_permission_date?->format('d/m/Y') ?? '—' }}
                                        </span>
                                        <flux:icon.arrow-right class="size-3 text-slate-400" />
                                        <span class="font-semibold text-slate-900 dark:text-white">
                                            {{ $latestExtension->last_new_permission_date?->format('d/m/Y') ?? '—' }}
                                        </span>
                                    </div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($latestExtension?->is_due)
                                    <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                @else
                                    <flux:badge size="sm" color="sky">Aktif</flux:badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data perpanjangan izin santri.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->permissions->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->permissions->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Detail Perpanjangan --}}
    <flux:modal wire:model="showDetailModal" class="w-full max-w-3xl !p-0 overflow-hidden rounded-3xl">
        @php
            $permission = $this->selectedPermission;
            $santri = $permission?->santri;
        @endphp
        <div class="bg-gradient-to-r from-indigo-600 to-sky-600 px-5 py-3">
            <h3 class="text-sm font-semibold text-white">Riwayat Perpanjangan Izin</h3>
            <p class="mt-0.5 text-[11px] text-white/80">
                {{ $santri?->name ?? 'Santri' }} · {{ $santri?->nis ?? '—' }}
            </p>
        </div>

        @if ($permission)
            <div class="max-h-[65vh] space-y-3 overflow-y-auto px-4 py-4 sm:px-5">
                @forelse ($permission->extensions as $extension)
                    <section wire:key="extension-detail-{{ $extension->id }}"
                        class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:badge size="sm" color="indigo">Perpanjangan ke-{{ $extension->renewal_cycle }}</flux:badge>
                                    @if ($extension->is_due)
                                        <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="sky">Aktif</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-2 text-xs font-semibold text-slate-800 dark:text-slate-100">
                                    {{ $extension->last_previous_permission_date?->format('d/m/Y') ?? '—' }}
                                    <flux:icon.arrow-right class="inline size-3 text-slate-400" />
                                    {{ $extension->last_new_permission_date?->format('d/m/Y') ?? '—' }}
                                </div>
                            </div>
                            @canany(['update', 'delete'], $extension)
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" />
                                    <flux:menu>
                                        @can('update', $extension)
                                            <flux:menu.item icon="pencil-square" x-data
                                                x-on:click="$dispatch('open-edit-extension', { id: {{ $extension->id }} })">
                                                Ubah
                                            </flux:menu.item>
                                        @endcan
                                        @can('delete', $extension)
                                            <flux:menu.separator />
                                            <flux:menu.item variant="danger" icon="trash"
                                                wire:click="delete({{ $extension->id }})"
                                                wire:confirm="Hapus perpanjangan ke-{{ $extension->renewal_cycle }} milik '{{ $santri?->name }}'?">
                                                Hapus
                                            </flux:menu.item>
                                        @endcan
                                    </flux:menu>
                                </flux:dropdown>
                            @endcanany
                        </div>
                        <dl class="mt-3 grid gap-2 text-[11px] sm:grid-cols-2">
                            <div>
                                <dt class="text-slate-400">Pemohon / Metode</dt>
                                <dd class="font-medium text-slate-700 dark:text-slate-200">
                                    {{ $extension->applicant_name ?: '—' }} / {{ ucfirst($extension->submission_method) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Tanggal dicatat</dt>
                                <dd class="font-medium text-slate-700 dark:text-slate-200">
                                    {{ $extension->created_at?->format('d/m/Y H:i') ?? '—' }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-400">Alasan</dt>
                                <dd class="font-medium text-slate-700 dark:text-slate-200">{{ $extension->reason ?: '—' }}</dd>
                            </div>
                            @if ($extension->violations->isNotEmpty())
                                <div class="sm:col-span-2">
                                    <dt class="text-slate-400">Pelanggaran terkait</dt>
                                    <dd class="font-medium text-slate-700 dark:text-slate-200">
                                        {{ $extension->violations->count() }} catatan
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </section>
                @empty
                    <p class="py-6 text-center text-xs text-slate-500">Belum ada detail perpanjangan.</p>
                @endforelse
            </div>
        @endif
        <div class="flex justify-end border-t border-slate-200 px-4 py-3 dark:border-slate-700">
            <flux:button size="sm" variant="ghost" wire:click="$set('showDetailModal', false)">Tutup</flux:button>
        </div>
    </flux:modal>

    <livewire:permission-extensions.create />
    <livewire:permission-extensions.edit />
</div>