<?php

use App\Models\PermissionLetter;
use App\Services\PermissionLetterService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public ?int $letterId = null;

    public string $verificationUrl = '';

    public function load(int $id, PermissionLetterService $service): void
    {
        $this->letterId = $id;
        unset($this->letter);

        if ($letter = $this->letter) {
            $this->verificationUrl = $service->verificationUrl($letter);
        }
    }

    #[On('letter-saved')]
    public function refreshDetail(PermissionLetterService $service): void
    {
        unset($this->letter);

        if ($letter = $this->letter) {
            $this->verificationUrl = $service->verificationUrl($letter);
        }
    }

    #[Computed]
    public function letter(): ?PermissionLetter
    {
        if (! $this->letterId) {
            return null;
        }

        return PermissionLetter::query()
            ->with([
                'formalInstitution:id,name',
                'permission:id,santri_id,is_sick,is_home,start_date,last_date,note_necessity',
                'permission.santri:id,name,nis,area_id,formal_institution_class_id',
                'permission.santri.area:id,name',
                'permission.santri.formalInstitutionClass:id,name',
            ])
            ->find($this->letterId);
    }

    public function revokeLetter(PermissionLetterService $service): void
    {
        $letter = PermissionLetter::query()->findOrFail($this->letterId);
        $this->authorize('revoke', $letter);
        $service->revokeLetter($letter);

        Flux::toast(text: 'Surat izin dicabut.', variant: 'warning');

        unset($this->letter);
        $this->dispatch('letter-saved');
    }

    public function markPrinted(PermissionLetterService $service): void
    {
        $letter = PermissionLetter::query()->findOrFail($this->letterId);
        $this->authorize('print', $letter);
        $service->recordPrint($letter);

        Flux::toast(text: 'Riwayat cetak surat izin berhasil dicatat.', variant: 'success');

        unset($this->letter);
        $this->dispatch('letter-saved');
    }
};
?>

<div x-data="{ show: false, copied: false }"
    x-on:open-detail-letter.window="show = true; copied = false; $wire.load($event.detail.id)"
    x-on:close-detail-letter.window="show = false"
    x-on:keydown.escape.window="if (show) show = false">

    <template x-teleport="body">
        <div x-show="show" x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 backdrop-blur-[2px]"
            @click.self="show = false">

            <div x-show="show"
                class="flex max-h-[92vh] w-full sm:max-w-md flex-col overflow-hidden bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-emerald-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.document-text class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Detail Surat Izin</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Verifikasi QR, status surat & riwayat cetak</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                @php
                    $l = $this->letter;
                    $santri = $l?->permission?->santri;
                @endphp

                <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3 text-xs">
                    <div wire:loading wire:target="load" class="space-y-3 py-2">
                        <div class="h-12 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div class="h-24 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                    </div>

                    <div wire:loading.remove wire:target="load">
                        @if ($l)
                            <div class="space-y-3">
                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $santri?->name ?? '—' }}</div>
                                            <div class="mt-0.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                                NIS: <span class="font-mono">{{ $santri?->nis ?? '—' }}</span> ·
                                                {{ $santri?->formalInstitutionClass?->name ?? '—' }} ·
                                                {{ $santri?->area?->name ?? '—' }}
                                            </div>
                                        </div>
                                        <flux:badge size="sm" :color="$l->status ? 'emerald' : 'rose'" class="shrink-0">
                                            {{ $l->status ? 'Valid' : 'Dicabut' }}
                                        </flux:badge>
                                    </div>
                                </div>

                                <dl class="divide-y divide-slate-100 dark:divide-zinc-800">
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Lembaga Formal</dt>
                                        <dd class="font-semibold text-slate-900 dark:text-white">{{ $l->formalInstitution?->name ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Tanggal Berlaku</dt>
                                        <dd class="font-medium text-slate-900 dark:text-white">{{ $l->effective_date?->format('d/m/Y') ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Periode Izin</dt>
                                        <dd class="font-medium text-slate-900 dark:text-white">
                                            {{ $l->permission?->start_date?->format('d/m/Y') ?? '—' }}
                                            s.d.
                                            {{ ($l->permission?->effective_end_date ?? $l->permission?->last_date)?->format('d/m/Y') ?? '—' }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between py-2 gap-3">
                                        <dt class="text-slate-500 dark:text-zinc-400">Riwayat Cetak</dt>
                                        <dd class="text-right font-medium text-slate-900 dark:text-white">
                                            {{ $l->print_count }}× dicetak
                                            @if ($l->last_printed_at)
                                                <div class="text-[10px] text-slate-400">
                                                    Terakhir: {{ $l->last_printed_at->format('d/m/Y H:i') }}
                                                </div>
                                            @endif
                                        </dd>
                                    </div>
                                </dl>

                                <div class="rounded-xl border border-sky-200/80 bg-sky-50/50 p-3 dark:border-sky-900/50 dark:bg-sky-950/20 space-y-1.5">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-700 dark:text-sky-300">
                                        URL Verifikasi QR
                                    </div>
                                    <div class="break-all rounded-lg bg-white/80 dark:bg-zinc-900/70 px-2.5 py-1.5 font-mono text-[10px] text-slate-700 dark:text-zinc-300 border border-sky-100 dark:border-sky-900/40">
                                        {{ $verificationUrl }}
                                    </div>
                                    <button type="button"
                                        @click="navigator.clipboard.writeText(@js($verificationUrl)); copied = true; setTimeout(() => copied = false, 2000)"
                                        class="inline-flex items-center gap-1 text-[10px] font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                        <flux:icon.clipboard-document class="size-3" />
                                        <span x-text="copied ? 'Tersalin!' : 'Salin Link Verifikasi'"></span>
                                    </button>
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

                    @if ($l)
                        @can('revoke', $l)
                            @if ($l->status)
                                <button type="button" wire:click="revokeLetter" wire:loading.attr="disabled"
                                    class="px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-rose-600 hover:bg-rose-700 transition">
                                    Cabut Surat
                                </button>
                            @endif
                        @endcan

                        @can('print', $l)
                            <button type="button" wire:click="markPrinted" wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-sky-600 hover:bg-sky-700 transition">
                                <flux:icon.printer class="size-3.5" />
                                Catat Cetak
                            </button>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>