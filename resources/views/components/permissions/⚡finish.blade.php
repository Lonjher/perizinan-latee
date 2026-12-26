<?php

use App\Enums\RegulationStatus;
use App\Livewire\Forms\FinishSantriPermissionForm;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public bool $showModal = false;

    public ?int $permissionId = null;

    public FinishSantriPermissionForm $form;

    #[On('open-finish-permission')]
    public function open(int $id): void
    {
        $permission = SantriPermission::query()
            ->with([
                'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                'santri.area:id,name',
                'santri.formalInstitutionClass:id,name',
                'extensions' => fn ($q) => $q->orderByDesc('renewal_cycle'),
            ])
            ->findOrFail($id);

        $this->authorize('finish', $permission);

        $this->resetValidation();
        $this->form->reset();
        $this->permissionId = $permission->id;
        $this->form->initFromPermission($permission);
        $this->form->is_exemption = false;

        $this->showModal = true;
        unset($this->permission);
    }

    public function save(SantriPermissionService $service): void
    {
        if (! $this->permissionId) {
            return;
        }

        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('finish', $permission);

        $this->form->submit($permission, $service);

        $this->showModal = false;
        $this->permissionId = null;
        unset($this->permission);

        $this->dispatch('permission-saved');
        Flux::toast(text: 'Perizinan santri berhasil diselesaikan.', variant: 'success');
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
                'extensions' => fn ($q) => $q->orderByDesc('renewal_cycle'),
            ])
            ->find($this->permissionId);
    }

    #[Computed]
    public function isLate(): bool
    {
        $deadline = $this->effectiveDeadline;
        if (! $deadline || ! $this->form->actual_finished_date) {
            return false;
        }

        return $this->form->actual_finished_date > $deadline->toDateString();
    }

    #[Computed]
    public function lateDays(): int
    {
        $deadline = $this->effectiveDeadline;
        if (! $deadline || ! $this->form->actual_finished_date) {
            return 0;
        }

        $diff = (int) $deadline->copy()->startOfDay()->diffInDays(
            \Illuminate\Support\Carbon::parse($this->form->actual_finished_date)->startOfDay(),
            false
        );

        return max(0, $diff);
    }

    #[Computed]
    public function effectiveDeadline(): ?\Carbon\CarbonInterface
    {
        $p = $this->permission;
        if (! $p) {
            return null;
        }

        $latestExt = $p->extensions->first();

        return $latestExt?->last_new_permission_date
            ?? $p->effective_end_date
            ?? $p->last_date;
    }

    #[Computed]
    public function regulationStatuses(): array
    {
        return [
            RegulationStatus::AKTIF()->value => RegulationStatus::AKTIF()->label,
            RegulationStatus::SELESAI()->value => RegulationStatus::SELESAI()->label,
        ];
    }
};
?>

<flux:modal wire:model="showModal" class="w-full max-w-md !p-0 overflow-hidden rounded-3xl">
    @php
        $p = $this->permission;
        $santri = $p?->santri;
        $deadline = $this->effectiveDeadline;
    @endphp

    <div class="bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2.5">
        <div class="flex items-center gap-2">
            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                <flux:icon.check-circle class="size-3.5 text-white" />
            </div>
            <div>
                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Selesaikan Perizinan</h3>
                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                    {{ $santri?->name ?? 'Santri' }}
                    @if ($santri?->nis)
                        · {{ $santri->nis }}
                    @endif
                </p>
            </div>
        </div>
    </div>

    @if ($p)
        <form wire:submit="save">
            <div class="px-4 sm:px-5 py-4 space-y-3.5 text-xs">
                {{-- Ringkasan Perizinan --}}
                <div class="grid grid-cols-2 gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div>
                        <div class="text-[10px] text-slate-400">Tanggal Mulai</div>
                        <div class="font-semibold text-slate-800 dark:text-zinc-200">
                            {{ $p->start_date?->format('d/m/Y') ?? '—' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400">Batas Akhir Efektif</div>
                        <div class="font-semibold {{ $this->isLate ? 'text-rose-600 dark:text-rose-400' : 'text-slate-800 dark:text-zinc-200' }}">
                            {{ $deadline?->format('d/m/Y') ?? '—' }}
                        </div>
                    </div>
                </div>

                {{-- Tanggal Kembali / Selesai --}}
                <flux:input type="date"
                    wire:model.live="form.actual_finished_date"
                    label="Tanggal Kembali / Selesai Aktual"
                    :min="$p->start_date?->toDateString()"
                    required
                    size="sm" />

                {{-- Indikator Keterlambatan --}}
                @if ($this->isLate)
                    <div class="rounded-xl border border-rose-200 bg-rose-50/80 px-3 py-2 text-[11px] text-rose-800 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-200">
                        Terlambat <strong>{{ $this->lateDays }} hari</strong> dari batas akhir efektif.
                        Pelanggaran akan dicatat/disinkronkan otomatis saat disimpan.
                    </div>

                    <div class="space-y-2.5 rounded-xl border border-slate-200 p-3 dark:border-zinc-700">
                        <flux:switch wire:model.live="form.is_exemption"
                            label="Berikan dispensasi keterlambatan" />

                        @if ($form->is_exemption)
                            <flux:textarea wire:model="form.exemption_excuse"
                                label="Alasan Dispensasi"
                                placeholder="Tuliskan alasan jelas mengapa diberikan dispensasi..."
                                rows="2"
                                required />
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                <button type="button" wire:click="$set('showModal', false)"
                    class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 transition">
                    <flux:icon.check-circle class="size-3.5" />
                    <span wire:loading.remove wire:target="save">Selesaikan Izin</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    @endif
</flux:modal>