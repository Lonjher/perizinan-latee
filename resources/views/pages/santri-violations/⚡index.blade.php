<?php

use App\Enums\ViolationType;
use App\Exports\SantriViolationsExport;
use App\Models\Area;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

new #[Title('Pelanggaran Santri')]
    class extends Component
    {
        use WithPagination;

        public string $search = '';

        public string $typeFilter = ''; // '' | 'lambat_kembali' | 'lambat_perpanjang' | 'lambat_verifikasi'

        public string $statusFilter = ''; // '' | 'pending' | 'verified' | 'exempted'

        public string $areaFilter = '';

        // Properti modal Verifikasi
        public bool $showVerifyModal = false;

        public ?int $selectedViolationId = null;

        public string $verifyDecision = 'done'; // 'done' | 'exemption'

        public string $exemptionExcuse = '';

        // Properti modal Detail
        public bool $showDetailModal = false;

        public function updatedSearch(): void
        {
            $this->resetPage();
        }

        public function updatedTypeFilter(): void
        {
            $this->resetPage();
        }

        public function updatedStatusFilter(): void
        {
            $this->resetPage();
        }

        public function updatedAreaFilter(): void
        {
            $this->resetPage();
        }

        public function resetFilters(): void
        {
            $this->reset(['search', 'typeFilter', 'statusFilter', 'areaFilter']);
            $this->resetPage();
        }

        public function openVerifyModal(int $id): void
        {
            $this->resetValidation(['verifyDecision', 'exemptionExcuse']);
            $violation = SantriViolation::query()->findOrFail($id);
            $this->authorize('verify', $violation);

            $this->selectedViolationId = $violation->id;
            $this->verifyDecision = $violation->is_exemption
                || $violation->permission?->actual_finished_date === null
                    ? 'exemption'
                    : 'done';
            $this->exemptionExcuse = $violation->exemption_excuse ?? '';
            $this->showVerifyModal = true;
            unset($this->selectedViolation);
        }

        public function rollbackVerification(int $id): void
        {
            $violation = SantriViolation::query()->findOrFail($id);
            $this->authorize('rollback', $violation);

            DB::transaction(function () use ($violation): void {
                $lockedViolation = SantriViolation::query()
                    ->whereKey($violation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->authorize('rollback', $lockedViolation);

                $lockedViolation->update([
                    'is_verified' => false,
                    'is_exemption' => null,
                    'exemption_excuse' => null,
                    'verified_at' => null,
                ]);
            });

            Flux::toast(text: 'Verifikasi pelanggaran berhasil dibatalkan.', variant: 'success');
            unset($this->violations, $this->stats, $this->selectedViolation);
        }

        public function openDetailModal(int $id): void
        {
            $this->selectedViolationId = $id;
            $this->showDetailModal = true;
            unset($this->selectedViolation);
        }

        public function submitVerification(): void
        {
            if (! $this->selectedViolationId) {
                abort(404);
            }

            $violation = SantriViolation::query()->findOrFail($this->selectedViolationId);
            $this->authorize('verify', $violation);

            $rules = [
                'verifyDecision' => ['required', 'in:done,exemption'],
            ];

            $messages = [
                'exemptionExcuse.required' => 'Alasan dispensasi wajib diisi.',
                'exemptionExcuse.min' => 'Alasan dispensasi minimal 5 karakter.',
            ];

            if ($this->verifyDecision === 'exemption') {
                $rules['exemptionExcuse'] = ['required', 'string', 'min:5', 'max:255'];
            }

            $this->validate($rules, $messages);

            $isExemption = $this->verifyDecision === 'exemption';

            DB::transaction(function () use ($violation, $isExemption): void {
                $permission = SantriPermission::query()
                    ->whereKey($violation->santri_permission_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedViolation = SantriViolation::query()
                    ->whereKey($violation->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->authorize('verify', $lockedViolation);

                if (! $isExemption && $permission->actual_finished_date === null) {
                    throw ValidationException::withMessages([
                        'verifyDecision' => 'Pelanggaran hanya dapat ditandai selesai setelah santri kembali.',
                    ]);
                }

                $lockedViolation->update([
                    'is_verified' => true,
                    'is_exemption' => $isExemption,
                    'exemption_excuse' => $isExemption ? trim($this->exemptionExcuse) : null,
                    'verified_at' => now(),
                ]);
            });

            $this->showVerifyModal = false;
            $this->reset(['selectedViolationId', 'exemptionExcuse']);
            $this->verifyDecision = 'done';

            Flux::toast(
                text: $isExemption
                    ? 'Pelanggaran diverifikasi dengan dispensasi.'
                    : 'Pelanggaran berhasil ditandai selesai.',
                variant: 'success'
            );

            unset($this->violations);
            unset($this->stats);
            unset($this->selectedViolation);
        }

        public function export()
        {
            $this->authorize('viewAny', SantriViolation::class);

            return Excel::download(
                new SantriViolationsExport(
                    $this->search,
                    $this->typeFilter,
                    $this->statusFilter,
                    $this->areaFilter,
                ),
                'pelanggaran-santri-'.now()->format('Ymd-His').'.xlsx',
            );
        }

        #[Computed]
        public function selectedViolation(): ?SantriViolation
        {
            if (! $this->selectedViolationId) {
                return null;
            }

            return SantriViolation::query()
                ->with([
                    'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                    'santri.area:id,name',
                    'santri.formalInstitutionClass:id,name',
                    'permission:id,is_sick,is_home,start_date,last_date,effective_end_date,actual_finished_date,note_necessity',
                    'extension:id,renewal_cycle,last_previous_permission_date,last_new_permission_date,reason',
                ])
                ->find($this->selectedViolationId);
        }

        #[Computed]
        public function areas(): Collection
        {
            return Area::query()->orderBy('name')->get(['id', 'name']);
        }

        #[Computed]
        public function violationTypes(): array
        {
            return [
                ViolationType::LAMBAT_KEMBALI()->value => ViolationType::LAMBAT_KEMBALI()->label,
                ViolationType::LAMBAT_PERPANJANG()->value => ViolationType::LAMBAT_PERPANJANG()->label,
                ViolationType::LAMBAT_VERIFIKASI()->value => ViolationType::LAMBAT_VERIFIKASI()->label,
            ];
        }

        #[Computed]
        public function stats(): array
        {
            $base = SantriViolation::query();

            return [
                'total' => (clone $base)->count(),
                'pending' => (clone $base)->where('is_verified', false)->count(),
                'done' => (clone $base)->where('is_verified', true)->where(function ($q): void {
                    $q->where('is_exemption', false)->orWhereNull('is_exemption');
                })->count(),
                'exempted' => (clone $base)->where('is_verified', true)->where('is_exemption', true)->count(),
            ];
        }

        #[Computed]
        public function violations(): LengthAwarePaginator
        {
            return SantriViolation::query()
                ->with([
                    'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                    'santri.area:id,name',
                    'santri.formalInstitutionClass:id,name',
                    'permission:id,is_sick,is_home,start_date,last_date,effective_end_date,actual_finished_date',
                    'extension:id,renewal_cycle,last_new_permission_date',
                ])
                ->when($this->search !== '', function ($query): void {
                    $keyword = '%'.trim($this->search).'%';
                    $query->whereHas('santri', function ($q) use ($keyword): void {
                        $q->where('name', 'like', $keyword)
                            ->orWhere('nis', 'like', $keyword);
                    });
                })
                ->when($this->typeFilter !== '', fn ($q) => $q->where('violation_type', $this->typeFilter))
                ->when($this->areaFilter !== '', function ($query): void {
                    $query->whereHas('santri', fn ($q) => $q->where('area_id', $this->areaFilter));
                })
                ->when($this->statusFilter === 'pending', fn ($q) => $q->where('is_verified', false))
                ->when($this->statusFilter === 'verified', fn ($q) => $q->where('is_verified', true)->where(function ($sub): void {
                    $sub->where('is_exemption', false)->orWhereNull('is_exemption');
                }))
                ->when($this->statusFilter === 'exempted', fn ($q) => $q->where('is_verified', true)->where('is_exemption', true))
                ->orderBy('is_verified')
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
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-rose-400/15 blur-2xl dark:bg-rose-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-rose-500 to-amber-500 text-white shadow-md shadow-rose-500/20">
                    <flux:icon.exclamation-triangle class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] text-rose-600 dark:text-rose-400">
                            Kamtib &amp; Kedisiplinan
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-rose-500"></span>
                            {{ $this->stats['total'] }} catatan
                        </span>
                    </div>

                    <h2 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Pelanggaran Santri
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Tercatat otomatis oleh sistem saat perizinan jatuh tempo. Admin &amp; Kamtib memverifikasi selesai atau dispensasi saat santri kembali.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div class="rounded-xl border border-amber-200/70 bg-amber-50/70 px-3 py-2 text-center dark:border-amber-900/50 dark:bg-amber-950/30">
                    <div class="text-sm font-bold text-amber-700 dark:text-amber-300">{{ $this->stats['pending'] }}</div>
                    <div class="text-[10px] font-medium text-amber-600/80 dark:text-amber-400/80">Menunggu</div>
                </div>
                <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-3 py-2 text-center dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300">{{ $this->stats['done'] }}</div>
                    <div class="text-[10px] font-medium text-emerald-600/80 dark:text-emerald-400/80">Selesai</div>
                </div>
                <div class="rounded-xl border border-sky-200/70 bg-sky-50/70 px-3 py-2 text-center dark:border-sky-900/50 dark:bg-sky-950/30">
                    <div class="text-sm font-bold text-sky-700 dark:text-sky-300">{{ $this->stats['exempted'] }}</div>
                    <div class="text-[10px] font-medium text-sky-600/80 dark:text-sky-400/80">Dispensasi</div>
                </div>
            </div>
        </div>
    </header>

    {{-- TOOLBAR --}}
    <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                placeholder="Cari nama atau NIS santri..." size="sm" />
        </div>

        <div class="w-full sm:w-48">
            <flux:select wire:model.live="typeFilter" size="sm">
                <flux:select.option value="">Semua Jenis</flux:select.option>
                @foreach ($this->violationTypes as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="w-full sm:w-44">
            <flux:select wire:model.live="areaFilter" size="sm">
                <flux:select.option value="">Semua Rayon</flux:select.option>
                @foreach ($this->areas as $area)
                    <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="w-full sm:w-44">
            <flux:select wire:model.live="statusFilter" size="sm">
                <flux:select.option value="">Semua Status</flux:select.option>
                <flux:select.option value="pending">Belum Diverifikasi</flux:select.option>
                <flux:select.option value="verified">Selesai</flux:select.option>
                <flux:select.option value="exempted">Dispensasi</flux:select.option>
            </flux:select>
        </div>

        @if ($search !== '' || $typeFilter !== '' || $statusFilter !== '' || $areaFilter !== '')
            <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                Reset
            </flux:button>
        @endif

        <flux:button variant="primary" size="sm" icon="arrow-down-tray" wire:click="export"
            class="sm:ml-auto">
            Export
        </flux:button>
    </div>

    {{-- TABLE --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="w-12 px-4 py-3 font-semibold text-center">No</th>
                        <th class="px-4 py-3 font-semibold">Santri</th>
                        <th class="px-4 py-3 font-semibold">Jenis Pelanggaran</th>
                        <th class="px-4 py-3 font-semibold">Keterlambatan</th>
                        <th class="px-4 py-3 font-semibold">Status Verifikasi</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->violations as $violation)
                        @php
                            $santri = $violation->santri;
                            $typeValue = (string) $violation->violation_type->value;
                            $typeColor = match ($typeValue) {
                                'lambat_kembali' => 'rose',
                                'lambat_perpanjang' => 'amber',
                                default => 'indigo',
                            };
                        @endphp
                        <tr wire:key="violation-{{ $violation->id }}"
                            wire:click="openDetailModal({{ $violation->id }})"
                            class="group cursor-pointer hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors">

                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->violations->firstItem() ?? 1) + $loop->index }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white group-hover:text-rose-700 dark:group-hover:text-rose-300 transition-colors">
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
                                        <span>{{ $santri->area->name }}@if ($santri->room_number) ({{ $santri->room_number }})@endif</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$typeColor">
                                    {{ $violation->violation_type->label }}
                                </flux:badge>
                                @if ($violation->extension)
                                    <div class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">
                                        Perpanjangan ke-{{ $violation->extension->renewal_cycle }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                <div class="font-semibold">
                                    {{ $violation->day_count ?? 0 }} hari
                                </div>
                                <div class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">
                                    Dicatat {{ $violation->created_at?->format('d/m/Y') ?? '—' }}
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                @if (! $violation->is_verified)
                                    <flux:badge size="sm" color="amber">Menunggu</flux:badge>
                                @elseif ($violation->is_exemption)
                                    <flux:badge size="sm" color="sky">Dispensasi</flux:badge>
                                    @if ($violation->exemption_excuse)
                                        <div class="mt-1 max-w-52 truncate text-[10px] text-slate-500 dark:text-slate-400" title="{{ $violation->exemption_excuse }}">
                                            {{ $violation->exemption_excuse }}
                                        </div>
                                    @endif
                                @else
                                    <flux:badge size="sm" color="emerald">Selesai</flux:badge>
                                @endif

                                @if ($violation->verified_at)
                                    <div class="mt-0.5 text-[10px] text-slate-400 dark:text-slate-500">
                                        {{ $violation->verified_at->format('d/m/Y H:i') }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-right" wire:click.stop>
                                @if (! $violation->is_verified)
                                    @can('verify', $violation)
                                        <flux:button size="xs" variant="primary" icon="check-badge"
                                            wire:click="openVerifyModal({{ $violation->id }})"
                                            class="!bg-emerald-600 hover:!bg-emerald-700 dark:!bg-emerald-500 dark:hover:!bg-emerald-400">
                                            Verifikasi
                                        </flux:button>
                                    @endcan
                                @else
                                    <flux:button size="xs" variant="ghost" icon="eye"
                                        wire:click="openDetailModal({{ $violation->id }})">
                                        Detail
                                    </flux:button>
                                    @can('rollback', $violation)
                                        <flux:button size="xs" variant="ghost" icon="arrow-uturn-left"
                                            wire:click="rollbackVerification({{ $violation->id }})"
                                            wire:confirm="Batalkan verifikasi pelanggaran ini?">
                                            Rollback
                                        </flux:button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data pelanggaran santri.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->violations->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->violations->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Verifikasi --}}
    <flux:modal wire:model="showVerifyModal" class="w-full max-w-md !p-0 overflow-hidden rounded-3xl">
        @php
            $v = $this->selectedViolation;
        @endphp

        <div class="bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2.5">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <flux:icon.check-badge class="size-3.5 text-white" />
                </div>
                <div>
                    <h3 class="text-[12.5px] font-semibold text-white leading-tight">Verifikasi Pelanggaran</h3>
                    <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                        {{ $v?->santri?->name ?? 'Santri' }} · {{ $v?->violation_type?->label }} ({{ $v?->day_count ?? 0 }} hari)
                    </p>
                </div>
            </div>
        </div>

        <form wire:submit="submitVerification">
            <div class="px-4 sm:px-5 py-4 space-y-3.5 text-xs">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-700 dark:text-zinc-300">Keputusan Verifikasi</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 transition {{ $verifyDecision === 'done' ? 'border-emerald-400 bg-emerald-50/70 dark:border-emerald-700 dark:bg-emerald-950/30' : 'border-slate-200 dark:border-zinc-700' }}">
                            <input type="radio" wire:model.live="verifyDecision" value="done" class="sr-only"
                                @disabled($v?->permission?->actual_finished_date === null) />
                            <flux:icon.check-circle class="size-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-white">Selesai</div>
                                <div class="text-[10px] text-slate-500 dark:text-zinc-400">Tanpa dispensasi</div>
                            </div>
                        </label>

                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 transition {{ $verifyDecision === 'exemption' ? 'border-sky-400 bg-sky-50/70 dark:border-sky-700 dark:bg-sky-950/30' : 'border-slate-200 dark:border-zinc-700' }}">
                            <input type="radio" wire:model.live="verifyDecision" value="exemption" class="sr-only" />
                            <flux:icon.shield-check class="size-4 text-sky-600 dark:text-sky-400 shrink-0" />
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-white">Dispensasi</div>
                                <div class="text-[10px] text-slate-500 dark:text-zinc-400">Alasan diterima</div>
                            </div>
                        </label>
                    </div>
                    @if ($v?->permission?->actual_finished_date === null)
                        <p class="text-[10px] text-amber-700 dark:text-amber-300">
                            Selesai hanya dapat dipilih setelah santri kembali. Dispensasi tetap dapat diverifikasi.
                        </p>
                    @endif
                </div>

                @if ($verifyDecision === 'exemption')
                    <div>
                        <flux:textarea wire:model="exemptionExcuse"
                            label="Alasan Dispensasi"
                            placeholder="Tuliskan alasan jelas mengapa pelanggaran diberikan dispensasi..."
                            rows="3"
                            required />
                        @error('exemptionExcuse')
                            <p class="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                @else
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-[11px] text-emerald-800 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-200">
                        Pelanggaran akan ditandai <strong>Selesai</strong> tanpa dispensasi dan waktu verifikasi dicatat otomatis.
                    </div>
                @endif
            </div>

            <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                <button type="button" wire:click="$set('showVerifyModal', false)"
                    class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="submitVerification"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white {{ $verifyDecision === 'exemption' ? 'bg-sky-600 hover:bg-sky-700' : 'bg-emerald-600 hover:bg-emerald-700' }} disabled:opacity-60 transition">
                    <flux:icon.check-badge class="size-3.5" />
                    <span wire:loading.remove wire:target="submitVerification">Simpan Verifikasi</span>
                    <span wire:loading wire:target="submitVerification">Menyimpan...</span>
                </button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Detail --}}
    <flux:modal wire:model="showDetailModal" class="w-full max-w-md !p-0 overflow-hidden rounded-3xl">
        @php
            $d = $this->selectedViolation;
            $p = $d?->permission;
        @endphp

        <div class="bg-gradient-to-r from-slate-800 to-slate-700 px-4 py-2.5">
            <h3 class="text-[12.5px] font-semibold text-white leading-tight">Detail Pelanggaran</h3>
            <p class="text-[10px] text-white/75 mt-0.5 leading-tight">{{ $d?->santri?->name ?? '—' }}</p>
        </div>

        @if ($d)
            <div class="px-4 sm:px-5 py-4 space-y-3 text-xs">
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <div class="text-[10px] text-slate-400">Jenis Pelanggaran</div>
                        <div class="font-semibold text-slate-900 dark:text-white">{{ $d->violation_type->label }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">Lama Terlambat</div>
                        <div class="font-semibold text-rose-600 dark:text-rose-400">{{ $d->day_count ?? 0 }} hari</div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">Periode Izin</div>
                        <div class="font-medium text-slate-800 dark:text-slate-200">
                            {{ $p?->start_date?->format('d/m/Y') ?? '—' }} s.d.
                            {{ ($p?->effective_end_date ?? $p?->last_date)?->format('d/m/Y') ?? '—' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">Tanggal Kembali</div>
                        <div class="font-medium text-slate-800 dark:text-slate-200">
                            {{ $p?->actual_finished_date?->format('d/m/Y') ?? 'Belum kembali' }}
                        </div>
                    </div>
                </div>

                @if ($d->extension)
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-[11px] text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                        Terkait perpanjangan ke-<strong>{{ $d->extension->renewal_cycle }}</strong>
                        (batas baru: {{ $d->extension->last_new_permission_date?->format('d/m/Y') ?? '—' }}).
                    </div>
                @endif

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 space-y-1 dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] text-slate-500">Status</span>
                        @if (! $d->is_verified)
                            <flux:badge size="sm" color="amber">Menunggu Verifikasi</flux:badge>
                        @elseif ($d->is_exemption)
                            <flux:badge size="sm" color="sky">Dispensasi</flux:badge>
                        @else
                            <flux:badge size="sm" color="emerald">Selesai</flux:badge>
                        @endif
                    </div>
                    @if ($d->verified_at)
                        <div class="flex items-center justify-between text-[10px] text-slate-500">
                            <span>Diverifikasi pada</span>
                            <span>{{ $d->verified_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                    @if ($d->is_exemption && $d->exemption_excuse)
                        <div class="pt-1 border-t border-slate-200 dark:border-zinc-700">
                            <div class="text-[10px] text-slate-400">Alasan Dispensasi:</div>
                            <p class="mt-0.5 text-[11px] text-slate-700 dark:text-zinc-200">{{ $d->exemption_excuse }}</p>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
            @if ($d && $d->is_verified)
                @can('rollback', $d)
                    <button type="button" wire:click="rollbackVerification({{ $d->id }})"
                        wire:confirm="Batalkan verifikasi pelanggaran ini?"
                        class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-amber-800 bg-amber-100 hover:bg-amber-200 dark:text-amber-200 dark:bg-amber-950/50 dark:hover:bg-amber-900/50 transition">
                        <flux:icon.arrow-uturn-left class="size-3.5" />
                        Rollback
                    </button>
                @endcan
            @endif
            @if ($d && ! $d->is_verified)
                @can('verify', $d)
                    <button type="button"
                        wire:click="$set('showDetailModal', false); openVerifyModal({{ $d->id }})"
                        class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 transition">
                        <flux:icon.check-badge class="size-3.5" />
                        Verifikasi
                    </button>
                @endcan
            @endif
            <button type="button" wire:click="$set('showDetailModal', false)"
                class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                Tutup
            </button>
        </div>
    </flux:modal>
</div>