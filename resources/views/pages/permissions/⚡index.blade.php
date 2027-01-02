<?php

use App\Enums\RegulationStatus;
use App\Models\SantriPermission;
use App\Models\SantriPermissionType;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Perizinan Santri')]
    class extends Component {
    use WithPagination;

    public string $search = '';

    public string $typeFilter = '';

    public string $categoryFilter = ''; // '' | 'sakit' | 'non_sakit'

    #[Url(as: 'status')]
    public string $statusFilter = '';

    #[Url]
    public string $sort = 'latest';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'typeFilter', 'categoryFilter', 'statusFilter', 'sort']);
        $this->resetPage();
    }

    #[On('permission-saved')]
    public function refreshList(): void
    {
        unset($this->permissions);
        unset($this->stats);
    }

    public function delete(int $id): void
    {
        $permission = SantriPermission::query()->findOrFail($id);
        $this->authorize('delete', $permission);
        $permission->delete();

        Flux::toast(text: 'Data perizinan santri berhasil dihapus.', variant: 'success');
        unset($this->permissions);
        unset($this->stats);
    }

    #[Computed]
    public function permissionTypes(): Collection
    {
        return SantriPermissionType::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function stats(): array
    {
        $base = SantriPermission::query();

        return [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('regulation_status', RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value)->count(),
            'active' => (clone $base)->where('regulation_status', RegulationStatus::AKTIF()->value)->count(),
            'expired' => (clone $base)->where('regulation_status', RegulationStatus::KADALUARSA()->value)->count(),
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
                'permissionType:id,name',
                'serviceType:id,name',
                'anamnesias:id,name',
            ])
            ->when($this->search !== '', function ($query): void {
                $keyword = '%' . trim($this->search) . '%';
                $query->where(function ($sub) use ($keyword): void {
                    $sub->where('note_necessity', 'like', $keyword)
                        ->orWhereHas('santri', function ($q) use ($keyword): void {
                            $q->where('name', 'like', $keyword)
                                ->orWhere('nis', 'like', $keyword);
                        });
                });
            })
            ->when($this->categoryFilter === 'sakit', function ($query): void {
                $query->where('is_sick', true);
            })
            ->when($this->categoryFilter === 'non_sakit', function ($query): void {
                $query->where('is_sick', false);
            })
            ->when($this->typeFilter !== '', function ($query): void {
                $query->where('santri_permission_type_id', $this->typeFilter);
            })
            ->when($this->statusFilter !== '', function ($query): void {
                $query->where('regulation_status', $this->statusFilter);
            })
            ->withMax('extensions', 'last_new_permission_date')
            ->when(
                auth()->user()?->hasAnyRole(['admin', 'dok', 'kamtib']),
                fn ($query) => $query->orderByRaw(
                    "CASE
                        WHEN santri_permissions.permission_status = 0
                            AND santri_permissions.actual_finished_date IS NULL
                            AND santri_permissions.regulation_status NOT IN ('selesai', 'ditolak')
                            AND date((SELECT MAX(pe.last_new_permission_date)
                                FROM permission_extensions pe
                                WHERE pe.santri_permission_id = santri_permissions.id
                                    AND pe.deleted_at IS NULL)) <= date(?) THEN 0
                        WHEN santri_permissions.permission_status = 0
                            AND santri_permissions.actual_finished_date IS NULL
                            AND santri_permissions.regulation_status NOT IN ('selesai', 'ditolak')
                            AND COALESCE(santri_permissions.effective_end_date, santri_permissions.last_date) < ?
                            AND NOT EXISTS (
                                SELECT 1 FROM permission_extensions pe
                                WHERE pe.santri_permission_id = santri_permissions.id
                                    AND pe.deleted_at IS NULL
                            ) THEN 1
                        ELSE 2
                    END",
                    [now()->toDateString(), now()->toDateString()]
                )
            )
            ->when($this->sort === 'oldest', fn ($query) => $query->oldest(), fn ($query) => $query->latest())
            ->paginate(10);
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

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-sky-600 text-white shadow-md shadow-sky-500/20">
                    <flux:icon.document-check class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="text-[10px] font-semibold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">
                            Layanan Santri
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-sky-500"></span>
                            {{ $this->stats['total'] }} pengajuan
                        </span>
                    </div>

                    <h2
                        class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Perizinan Santri
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola pengajuan izin sakit maupun non-sakit, verifikasi, hingga pencatatan kepulangan santri.
                    </p>
                </div>
            </div>

            {{-- Ringkasan Status Cepat --}}
            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div
                    class="rounded-xl border border-amber-200/70 bg-amber-50/70 px-3 py-2 text-center dark:border-amber-900/50 dark:bg-amber-950/30">
                    <div class="text-sm font-bold text-amber-700 dark:text-amber-300">{{ $this->stats['pending'] }}</div>
                    <div class="text-[10px] font-medium text-amber-600/80 dark:text-amber-400/80">Menunggu</div>
                </div>
                <div
                    class="rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-3 py-2 text-center dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300">{{ $this->stats['active'] }}</div>
                    <div class="text-[10px] font-medium text-emerald-600/80 dark:text-emerald-400/80">Aktif</div>
                </div>
                <div
                    class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 text-center dark:border-slate-700 dark:bg-slate-800/50">
                    <div class="text-sm font-bold text-slate-700 dark:text-slate-300">{{ $this->stats['expired'] }}</div>
                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Kadaluarsa</div>
                </div>
            </div>
        </div>
    </header>

    {{-- Toolbar Pencarian & Filter --}}
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
        <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    placeholder="Cari nama, NIS, atau keperluan..." size="sm" />
            </div>

            <div class="w-full sm:w-36">
                <flux:select wire:model.live="categoryFilter" size="sm">
                    <flux:select.option value="">Semua Kategori</flux:select.option>
                    <flux:select.option value="sakit">Izin Sakit</flux:select.option>
                    <flux:select.option value="non_sakit">Non-Sakit</flux:select.option>
                </flux:select>
            </div>

            <div class="w-full sm:w-44">
                <flux:select wire:model.live="typeFilter" size="sm">
                    <flux:select.option value="">Semua Jenis Izin</flux:select.option>
                    @foreach ($this->permissionTypes as $type)
                        <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-full sm:w-48">
                <flux:select wire:model.live="statusFilter" size="sm">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::DIJADWALKAN()->value }}">
                        {{ RegulationStatus::DIJADWALKAN()->label }}
                    </flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value }}">
                        {{ RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->label }}
                    </flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::AKTIF()->value }}">
                        {{ RegulationStatus::AKTIF()->label }}
                    </flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::DITOLAK()->value }}">
                        {{ RegulationStatus::DITOLAK()->label }}
                    </flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::SELESAI()->value }}">
                        {{ RegulationStatus::SELESAI()->label }}
                    </flux:select.option>
                    <flux:select.option value="{{ RegulationStatus::KADALUARSA()->value }}">
                        {{ RegulationStatus::KADALUARSA()->label }}
                    </flux:select.option>
                </flux:select>
            </div>

            @if ($search !== '' || $categoryFilter !== '' || $typeFilter !== '' || $statusFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                    Reset
                </flux:button>
            @endif
        </div>

        @can('create', \App\Models\SantriPermission::class)
            <div class="shrink-0">
                <flux:button variant="primary" size="sm" icon="plus" x-data
                    class="w-full sm:w-auto !bg-sky-600 hover:!bg-sky-700 dark:!bg-sky-500 dark:hover:!bg-sky-400 shadow-sm shadow-sky-500/20"
                    x-on:click="$dispatch('open-create-permission')">
                    Buat Perizinan
                </flux:button>
            </div>
        @endcan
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
                        <th class="px-4 py-3 font-semibold">Santri</th>
                        <th class="px-4 py-3 font-semibold">Jenis / Keperluan</th>
                        <th class="px-4 py-3 font-semibold">Periode Izin</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->permissions as $permission)
                        @php
                            $isSakit = (bool) $permission->is_sick;
                            $isHome = (bool) $permission->is_home;

                            $effectiveEndDate = $permission->effective_end_date ?? $permission->last_date;
                            $latestExtensionDate = $permission->extensions_max_last_new_permission_date;
                            $canSeeDateAlerts = auth()->user()?->hasAnyRole(['admin', 'dok', 'kamtib']) ?? false;
                            $extensionDateReached = $canSeeDateAlerts
                                && $latestExtensionDate !== null
                                && substr((string) $latestExtensionDate, 0, 10) <= now()->toDateString()
                                && ! $permission->isFinished();
                            $expiredWithoutExtension = $canSeeDateAlerts
                                && $latestExtensionDate === null
                                && $effectiveEndDate !== null
                                && $effectiveEndDate->toDateString() < now()->toDateString()
                                && ! $permission->isFinished()
                                && ! $permission->regulation_status->equals(RegulationStatus::DITOLAK());
                            $hasExtension = $permission->effective_end_date !== null
                                && $permission->last_date !== null
                                && $permission->effective_end_date->gt($permission->last_date);

                            $statusEnum = $permission->regulation_status instanceof RegulationStatus
                                ? $permission->regulation_status
                                : RegulationStatus::from($permission->regulation_status);

                            $badgeColor = match ($statusEnum->value) {
                                RegulationStatus::AKTIF()->value => 'emerald',
                                RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value => 'amber',
                                RegulationStatus::DITOLAK()->value => 'rose',
                                RegulationStatus::DIJADWALKAN()->value => 'indigo',
                                RegulationStatus::SELESAI()->value => 'sky',
                                RegulationStatus::KADALUARSA()->value => 'orange',
                                default => 'zinc',
                            };
                        @endphp

                        <tr wire:key="permission-{{ $permission->id }}"
                            x-data
                            x-on:click="$dispatch('open-detail-permission', { id: {{ $permission->id }} })"
                            class="group cursor-pointer transition-colors {{ $extensionDateReached ? 'bg-amber-50/70 dark:bg-amber-950/20' : ($expiredWithoutExtension ? 'bg-rose-50/70 dark:bg-rose-950/20' : '') }} hover:bg-sky-50/50 dark:hover:bg-slate-800/50">

                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->permissions->firstItem() ?? 1) + $loop->index }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white group-hover:text-sky-700 dark:group-hover:text-sky-300 transition-colors">
                                    {{ $permission->santri?->name ?? '—' }}
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 dark:text-slate-400">
                                    <span class="font-mono">{{ $permission->santri?->nis ?? '—' }}</span>
                                    @if ($permission->santri?->formalInstitutionClass)
                                        <span>·</span>
                                        <span>{{ $permission->santri->formalInstitutionClass->name }}</span>
                                    @endif
                                    @if ($permission->santri?->area)
                                        <span>·</span>
                                        <span>{{ $permission->santri->area->name }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($isSakit)
                                        <flux:badge size="sm" color="rose">Sakit</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="sky">Non-Sakit</flux:badge>
                                    @endif

                                    @if ($isHome)
                                        <flux:badge size="sm" color="amber" icon="home">Pulang</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">Tidak Pulang</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-1 text-[11px] font-medium text-slate-800 dark:text-slate-200">
                                    @if ($isSakit)
                                        {{ $permission->serviceType?->name ?? '—' }}
                                    @else
                                        {{ $permission->permissionType?->name ?? '—' }}
                                    @endif
                                </div>
                                <div class="mt-0.5 line-clamp-1 text-[10px] text-slate-500 dark:text-slate-400">
                                    @if ($isSakit && $permission->anamnesias->isNotEmpty())
                                        {{ $permission->anamnesias->pluck('name')->join(', ') }}
                                    @else
                                        {{ $permission->note_necessity ?? '—' }}
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                <div>
                                    {{ $permission->start_date?->format('d/m/Y') ?? '—' }}
                                    <span class="text-slate-400">s.d.</span>
                                    @if ($effectiveEndDate)
                                        <span class="font-medium {{ $hasExtension ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                            {{ $effectiveEndDate->format('d/m/Y') }}
                                        </span>
                                    @else
                                        <span>—</span>
                                    @endif
                                </div>

                                @if ($hasExtension)
                                    <div class="mt-0.5 inline-flex items-center gap-1 text-[10px] font-medium text-indigo-600 dark:text-indigo-400">
                                        <span>Diperpanjang</span>
                                        <span class="text-slate-400 line-through">
                                            {{ $permission->last_date->format('d/m/Y') }}
                                        </span>
                                    </div>
                                @endif
                                @if ($extensionDateReached)
                                    <div class="mt-1">
                                        <flux:badge size="sm" color="amber">Tanggal perpanjangan tercapai</flux:badge>
                                    </div>
                                @elseif ($expiredWithoutExtension)
                                    <div class="mt-1">
                                        <flux:badge size="sm" color="rose">Melewati tanggal efektif, belum diperpanjang</flux:badge>
                                    </div>
                                @endif

                                @if ($permission->tp_to_p_date)
                                    <div class="mt-0.5 inline-flex items-center gap-1 text-[10px] font-medium text-amber-600 dark:text-amber-400">
                                        <span>Dialihkan TP → P: {{ $permission->tp_to_p_date->format('d/m/Y') }}</span>
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$badgeColor">
                                    {{ $statusEnum->label }}
                                </flux:badge>
                            </td>

                            <td class="px-2 sm:px-3 py-2 text-right" @click.stop>
                                @canany(['update', 'finish', 'delete'], $permission)
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" class="!p-1 rounded-full text-slate-400
                                                        hover:bg-slate-100 hover:text-slate-600
                                                        dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300
                                                        hover:scale-110 active:scale-95
                                                        opacity-70 group-hover:opacity-100 transition-all duration-150" />

                                        <flux:menu>
                                            @can('update', $permission)
                                                <flux:menu.item icon="pencil-square" x-data
                                                    x-on:click="$dispatch('open-edit-permission', { id: {{ $permission->id }} })">
                                                    Ubah
                                                </flux:menu.item>
                                            @endcan
                                            @can('finish', $permission)
                                                <flux:menu.item icon="check-circle" x-data
                                                    x-on:click="$dispatch('open-finish-permission', { id: {{ $permission->id }} })">
                                                    Selesaikan Izin
                                                </flux:menu.item>
                                            @endcan

                                            @can('delete', $permission)
                                                <flux:menu.separator />

                                                <flux:menu.item variant="danger" icon="trash"
                                                    wire:click="delete({{ $permission->id }})"
                                                    wire:confirm="Hapus pengajuan izin milik '{{ $permission->santri?->name }}'?">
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
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data perizinan santri.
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

    <livewire:permissions.create />
    <livewire:permissions.edit />
    <livewire:permissions.detail />
    <livewire:permissions.finish />
    <livewire:permission-extensions.create />
</div>