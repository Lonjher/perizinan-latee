<?php

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public ?int $permissionId = null;

    public string $rejection_excuse = '';

    public ?string $last_date = null;

    public function load(int $id): void
    {
        $this->resetErrorBag();
        $this->rejection_excuse = '';
        $this->permissionId = $id;
        unset($this->permission);
        unset($this->extensions);
        $this->last_date = $this->permission?->last_date?->toDateString();
    }

    #[On('extension-saved')]
    #[On('permission-saved')]
    public function refreshDetail(): void
    {
        unset($this->permission);
        unset($this->extensions);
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

    #[Computed]
    public function extensions(): Collection
    {
        if (! $this->permissionId) {
            return new Collection();
        }

        return PermissionExtension::query()
            ->where('santri_permission_id', $this->permissionId)
            ->orderByDesc('renewal_cycle')
            ->get();
    }

    public function approve(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('verify', $permission);

        $updatePayload = [
            'regulation_status' => RegulationStatus::AKTIF(),
            'rejection_excuse' => null,
        ];

        if ($permission->last_date === null) {
            $minDate = $permission->start_date?->toDateString();
            $rules = ['required', 'date'];
            if ($minDate !== null) {
                $rules[] = 'after_or_equal:' . $minDate;
            }

            $this->validate([
                'last_date' => $rules,
            ], [
                'last_date.required' => 'Tanggal akhir/selesai wajib diisi sebelum menyetujui perizinan.',
                'last_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai.',
            ]);

            $updatePayload['last_date'] = $this->last_date;
            $updatePayload['effective_end_date'] = $this->last_date;
        }

        $permission->update($updatePayload);

        Flux::toast(text: 'Perizinan santri disetujui.', variant: 'success');
        $this->dispatch('permission-saved');
        $this->dispatch('close-detail-permission');
    }

    public function reject(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('verify', $permission);

        $this->validate([
            'rejection_excuse' => ['required', 'string', 'max:255'],
        ], [
            'rejection_excuse.required' => 'Alasan penolakan wajib diisi.',
        ]);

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

                @php
                    $p = $this->permission;
                    $extensions = $this->extensions;
                    $extensionCount = $extensions->count();
                    $latestExtension = $extensions->first();
                    $effectiveEndDate = $latestExtension?->last_new_permission_date ?? $p?->effective_end_date ?? $p?->last_date;
                    $statusEnum = null;

                    if ($p) {
                        $statusEnum = $p->regulation_status instanceof RegulationStatus
                            ? $p->regulation_status
                            : RegulationStatus::from($p->regulation_status);
                    }
                @endphp

                <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3 text-xs">
                    <div wire:loading wire:target="load" class="space-y-3 py-2">
                        <div class="h-12 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-24 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                    </div>

                    <div wire:loading.remove wire:target="load">
                        @if ($p)
                            <div class="space-y-3">
                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $p->santri?->name ?? '—' }}</div>
                                            <div class="mt-0.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                                NIS: <span class="font-mono">{{ $p->santri?->nis }}</span> ·
                                                {{ $p->santri?->formalInstitutionClass?->name ?? '—' }} ·
                                                {{ $p->santri?->area?->name ?? '—' }}
                                            </div>
                                        </div>
                                        @if ($statusEnum)
                                            @php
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
                                            <flux:badge size="sm" :color="$badgeColor" class="shrink-0">
                                                {{ $statusEnum->label }}
                                            </flux:badge>
                                        @endif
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
                                        <dt class="text-slate-500 dark:text-zinc-400">Tanggal Awal</dt>
                                        <dd class="font-medium text-slate-900 dark:text-white">
                                            {{ $p->start_date?->format('d/m/Y') ?? '—' }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Tanggal Akhir</dt>
                                        <dd class="text-right">
                                            @if ($effectiveEndDate)
                                                <div class="font-medium {{ $extensionCount > 0 ? 'font-semibold text-indigo-600 dark:text-indigo-400' : 'text-slate-900 dark:text-white' }}">
                                                    {{ $effectiveEndDate->format('d/m/Y') }}
                                                </div>
                                            @else
                                                <span class="font-medium text-rose-600 dark:text-rose-400">Belum diisi</span>
                                            @endif
                                            @if ($extensionCount > 0 && $p->last_date)
                                                <div class="mt-0.5 text-[10px] text-slate-400">
                                                    Batas awal: <span class="line-through">{{ $p->last_date->format('d/m/Y') }}</span>
                                                </div>
                                            @endif
                                        </dd>
                                    </div>
                                    @if ($p->tp_to_p_date)
                                        <div class="flex justify-between py-2 gap-3">
                                            <dt class="text-slate-500 dark:text-zinc-400">Dialihkan ke Pulang (TP → P)</dt>
                                            <dd class="font-medium text-amber-600 dark:text-amber-400">{{ $p->tp_to_p_date->format('d/m/Y') }}</dd>
                                        </div>
                                    @endif
                                    @if ($p->note_necessity)
                                        <div class="py-2">
                                            <dt class="text-slate-500 dark:text-zinc-400 mb-1">
                                                {{ $p->is_sick ? 'Catatan' : 'Keperluan' }}
                                            </dt>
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

                                {{-- Riwayat Perpanjangan --}}
                                <div class="rounded-xl border border-indigo-200/70 bg-indigo-50/40 p-3 dark:border-indigo-900/50 dark:bg-indigo-950/20 space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 font-semibold text-indigo-800 dark:text-indigo-200">
                                            <flux:icon.calendar-days class="size-3.5" />
                                            <span>Riwayat Perpanjangan</span>
                                        </div>
                                        <flux:badge size="sm" :color="$extensionCount > 0 ? 'indigo' : 'zinc'">
                                            {{ $extensionCount }}× diajukan
                                        </flux:badge>
                                    </div>

                                    @forelse ($extensions as $ext)
                                        <div wire:key="detail-ext-{{ $ext->id }}"
                                            class="rounded-lg border border-indigo-100 bg-white/90 p-2.5 space-y-1 dark:border-indigo-900/40 dark:bg-zinc-900/80">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-semibold text-indigo-700 dark:text-indigo-300">
                                                        Perpanjangan ke-{{ $ext->renewal_cycle }}
                                                    </span>
                                                    @if ($ext->is_due)
                                                        <flux:badge size="sm" color="rose">Jatuh Tempo</flux:badge>
                                                    @endif
                                                </div>
                                                <span class="text-[10px] capitalize text-slate-400 dark:text-zinc-500">
                                                    {{ $ext->submission_method }}
                                                </span>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span class="text-slate-400 line-through">
                                                    {{ $ext->last_previous_permission_date?->format('d/m/Y') ?? '—' }}
                                                </span>
                                                <flux:icon.arrow-right class="size-3 text-slate-400" />
                                                <span class="font-semibold text-slate-900 dark:text-white">
                                                    {{ $ext->last_new_permission_date?->format('d/m/Y') ?? '—' }}
                                                </span>
                                            </div>

                                            @if ($ext->reason)
                                                <p class="text-[11px] text-slate-600 dark:text-zinc-300">
                                                    {{ $ext->reason }}
                                                </p>
                                            @endif

                                            <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                                <span>Pemohon: {{ $ext->applicant_name ?: '—' }}</span>
                                                @if ($ext->attachment)
                                                    <a href="{{ \Illuminate\Support\Facades\Storage::url($ext->attachment) }}"
                                                        target="_blank" rel="noopener"
                                                        class="inline-flex items-center gap-1 font-medium text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                                        <flux:icon.photo class="size-3" />
                                                        Lihat Bukti
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @empty
                                        <p class="text-[11px] text-slate-500 dark:text-zinc-400">
                                            Belum ada perpanjangan yang diajukan untuk izin ini.
                                        </p>
                                    @endforelse
                                </div>

                                @if ($statusEnum?->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()) && $p->last_date === null)
                                    @can('verify', $p)
                                        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3 dark:border-amber-900/50 dark:bg-amber-950/30">
                                            <p class="mb-2 text-[11px] font-medium text-amber-800 dark:text-amber-300">
                                                Tanggal akhir belum diisi oleh DOK. Wajib diisi sebelum menyetujui perizinan.
                                            </p>
                                            <flux:input type="date" wire:model="last_date" label="Tanggal Akhir / Selesai"
                                                :min="$p->start_date?->toDateString()" required size="sm" />
                                        </div>
                                    @endcan
                                @endif

                                <div x-show="showReject" x-cloak class="pt-1">
                                    <flux:input wire:model="rejection_excuse" label="Alasan Penolakan" placeholder="Wajib diisi..." size="sm" />
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="shrink-0 flex flex-wrap items-center justify-end gap-2 px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" @click="show = false"
                        class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                        Tutup
                    </button>

                    @if ($statusEnum?->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()))
                        @can('verify', $p)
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
                        @endcan
                    @endif

                    @if ($statusEnum?->equals(RegulationStatus::AKTIF(), RegulationStatus::KADALUARSA()))
                        @can('create', [\App\Models\PermissionExtension::class, $p])
                            <button type="button"
                                x-on:click="$dispatch('open-create-extension', { permissionId: {{ $permissionId }} })"
                                class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full
                                    text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/50
                                    border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-100 transition">
                                <flux:icon.calendar-days class="size-3.5" />
                                Perpanjang Izin
                            </button>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>