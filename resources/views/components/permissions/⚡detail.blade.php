<?php

use App\Enums\RegulationStatus;
use App\Models\SantriPermission;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public ?int $permissionId = null;

    public string $rejection_excuse = '';

    public function load(int $id): void
    {
        $this->resetErrorBag();
        $this->rejection_excuse = '';
        $this->permissionId = $id;
        unset($this->permission);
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
            ])
            ->find($this->permissionId);
    }

    public function approve(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $permission->update([
            'regulation_status' => RegulationStatus::DISETUJUI(),
            'rejection_excuse' => null,
        ]);

        Flux::toast(text: 'Perizinan santri disetujui.', variant: 'success');
        $this->dispatch('permission-saved');
        $this->dispatch('close-detail-permission');
    }

    public function reject(): void
    {
        $this->validate([
            'rejection_excuse' => ['required', 'string', 'max:255'],
        ], [
            'rejection_excuse.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $permission = SantriPermission::query()->findOrFail($this->permissionId);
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
                class="flex max-h-[92vh] w-full sm:max-w-md flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.document-magnifying-glass class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Detail & Verifikasi Izin</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Tinjau rincian sebelum menyetujui atau menolak</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3 text-xs">
                    <div wire:loading wire:target="load" class="space-y-3 py-2">
                        <div class="h-12 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-24 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                    </div>

                    <div wire:loading.remove wire:target="load">
                        @if ($p = $this->permission)
                            <div class="space-y-3">
                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $p->santri?->name ?? '—' }}</div>
                                    <div class="mt-0.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                        NIS: <span class="font-mono">{{ $p->santri?->nis }}</span> ·
                                        {{ $p->santri?->formalInstitutionClass?->name ?? '—' }} ·
                                        {{ $p->santri?->area?->name ?? '—' }}
                                    </div>
                                </div>

                                <dl class="divide-y divide-slate-100 dark:divide-zinc-800">
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Kategori</dt>
                                        <dd class="font-semibold text-slate-900 dark:text-white">
                                            {{ $p->is_sick ? 'Izin Sakit' : 'Izin Non-Sakit' }}
                                            @if ($p->is_home) · Pulang @endif
                                        </dd>
                                    </div>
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
                                        <div class="py-2 space-y-1">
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
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Periode</dt>
                                        <dd class="font-medium text-slate-900 dark:text-white">
                                            {{ $p->start_date?->format('d/m/Y') ?? '—' }}
                                            @if ($p->last_date) s.d. {{ $p->last_date->format('d/m/Y') }} @endif
                                        </dd>
                                    </div>
                                    @if ($p->tp_to_p_date)
                                        <div class="flex justify-between py-2 gap-3">
                                            <dt class="text-slate-500 dark:text-zinc-400">Kembali ke Pondok</dt>
                                            <dd class="font-medium text-slate-900 dark:text-white">{{ $p->tp_to_p_date->format('d/m/Y') }}</dd>
                                        </div>
                                    @endif
                                    @if ($p->note_necessity)
                                        <div class="py-2">
                                            <dt class="text-slate-500 dark:text-zinc-400 mb-1">Keperluan / Catatan</dt>
                                            <dd class="text-slate-800 dark:text-zinc-200">{{ $p->note_necessity }}</dd>
                                        </div>
                                    @endif
                                    @if ($p->applicant_name || $p->applicant_phone_number)
                                        <div class="py-2">
                                            <dt class="text-slate-500 dark:text-zinc-400 mb-0.5">Pemohon</dt>
                                            <dd class="text-slate-800 dark:text-zinc-200">
                                                {{ $p->applicant_name ?? '—' }}
                                                @if ($p->applicant_family_status) ({{ $p->applicant_family_status }}) @endif
                                                @if ($p->applicant_phone_number) · <span class="font-mono">{{ $p->applicant_phone_number }}</span> @endif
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

                                <div x-show="showReject" x-cloak class="pt-1">
                                    <flux:input wire:model="rejection_excuse" label="Alasan Penolakan" placeholder="Wajib diisi..." size="sm" />
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="shrink-0 flex items-center justify-end gap-2 px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" @click="show = false"
                        class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                        Tutup
                    </button>

                    @if ($this->permission && ($this->permission->regulation_status instanceof RegulationStatus ? $this->permission->regulation_status->value : $this->permission->regulation_status) === 'menunggu_verifikasi_kamtib')
                        <button type="button" x-show="!showReject" @click="showReject = true"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-rose-600 hover:bg-rose-700 transition">
                            Tolak
                        </button>
                        <button type="button" x-show="showReject" x-cloak wire:click="reject" wire:loading.attr="disabled"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-rose-600 hover:bg-rose-700 transition">
                            Konfirmasi Tolak
                        </button>
                        <button type="button" x-show="!showReject" wire:click="approve" wire:loading.attr="disabled"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 transition">
                            Setujui
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>