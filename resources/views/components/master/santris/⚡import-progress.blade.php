<?php

use App\Models\Santri;
use App\Models\SantriImport;
use App\Livewire\Concerns\AuthorizesAdmin;
use Flux\Flux;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    use AuthorizesAdmin;

    public bool $show = false;

    public ?int $importId = null;

    public bool $notifiedDone = false;

    public bool $confirmingCancel = false;

    public string $cancelMode = 'keep'; // 'keep' | 'rollback'

    #[On('open-import-progress')]
    public function open(?int $importId = null): void
    {
        if ($importId) {
            $this->importId = $importId;
        } else {
            $latest = SantriImport::query()
                ->whereIn('status', ['pending', 'processing'])
                ->latest()
                ->first()
                ?? SantriImport::query()->latest()->first();

            $this->importId = $latest?->id;
        }

        $this->notifiedDone = false;
        $this->confirmingCancel = false;
        $this->cancelMode = 'keep';
        $this->show = true;
        unset($this->importRecord);
    }

    public function close(): void
    {
        $this->confirmingCancel = false;
        $this->show = false;
    }

    public function requestCancel(): void
    {
        $this->cancelMode = 'keep';
        $this->confirmingCancel = true;
    }

    public function dismissCancel(): void
    {
        $this->confirmingCancel = false;
    }

    public function confirmCancel(): void
    {
        $this->authorizeAdmin();

        $record = $this->importRecord;
        if (! $record || ! $record->isRunning()) {
            $this->confirmingCancel = false;
            return;
        }

        // 1. Batalkan batch queue jika ada
        if ($record->batch_id) {
            Bus::findBatch($record->batch_id)?->cancel();
        }

        $deletedCount = 0;

        // 2. Tandai status dibatalkan & jalankan rollback jika dipilih
        DB::transaction(function () use ($record, &$deletedCount): void {
            /** @var SantriImport|null $locked */
            $locked = SantriImport::query()->whereKey($record->id)->lockForUpdate()->first();
            if (! $locked) {
                return;
            }

            $updates = [
                'status' => 'cancelled',
                'rollback_on_cancel' => $this->cancelMode === 'rollback',
                'finished_at' => now(),
            ];

            if ($this->cancelMode === 'rollback') {
                $createdIds = $locked->created_santri_ids ?? [];
                if (! empty($createdIds)) {
                    $deletedCount = Santri::query()->whereIn('id', $createdIds)->forceDelete();
                }

                $updates['created_count'] = 0;
                $updates['created_santri_ids'] = [];
            }

            $locked->update($updates);
        });

        $this->confirmingCancel = false;
        $this->notifiedDone = true;
        unset($this->importRecord);

        $this->dispatch('santri-imported');

        if ($this->cancelMode === 'rollback') {
            Flux::toast(
                text: "Import dibatalkan dan {$deletedCount} data santri baru telah dihapus (rollback).",
                variant: 'warning'
            );
        } else {
            Flux::toast(
                text: 'Import dibatalkan. Data yang sudah masuk tetap disimpan.',
                variant: 'info'
            );
        }
    }

    public function pollProgress(): void
    {
        unset($this->importRecord);

        $record = $this->importRecord;
        if (! $record) {
            return;
        }

        if (! $record->isRunning() && ! $this->notifiedDone) {
            $this->notifiedDone = true;
            $this->confirmingCancel = false;
            $this->dispatch('santri-imported');

            if ($record->status === 'completed') {
                Flux::toast(
                    text: "Import selesai: {$record->created_count} baru, {$record->updated_count} diperbarui.",
                    variant: 'success'
                );
            } elseif ($record->status === 'cancelled') {
                Flux::toast(
                    text: 'Proses import telah dibatalkan.',
                    variant: 'info'
                );
            } else {
                Flux::toast(
                    text: 'Import selesai dengan kendala. Silakan cek detail kegagalan.',
                    variant: 'warning'
                );
            }
        }
    }

    #[Computed]
    public function importRecord(): ?SantriImport
    {
        if (! $this->importId) {
            return null;
        }

        return SantriImport::query()->find($this->importId);
    }
};
?>

@php
    $record = $this->importRecord;
    $isRunning = $record?->isRunning() ?? false;
    $percent = $record?->progressPercent() ?? 0;
@endphp

<flux:modal wire:model="show" :dismissible="false" :closable="false"
    class="w-full max-w-lg !p-0 overflow-hidden rounded-3xl border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-900">

    {{-- Polling diletakkan langsung di dalam modal (aman tanpa x-teleport) --}}
    @if ($show && $isRunning && ! $confirmingCancel)
        <div wire:key="import-progress-poll" wire:poll.2s="pollProgress" class="hidden"></div>
    @endif

    {{-- HEADER --}}
    <div class="shrink-0 bg-gradient-to-r {{ $record?->status === 'cancelled' ? 'from-slate-600 to-zinc-700' : 'from-sky-600 to-indigo-600' }} px-5 py-3.5">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    @if ($isRunning)
                        <svg class="animate-spin size-4 text-white" viewBox="0 0 24 24" fill="none">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                            <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                        </svg>
                    @elseif ($record?->status === 'cancelled')
                        <flux:icon.no-symbol class="size-4 text-white" />
                    @else
                        <flux:icon.check-badge class="size-4 text-white" />
                    @endif
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-white leading-tight">
                        Status Import Santri
                    </h3>
                    <p class="text-[11px] text-white/80 mt-0.5 truncate">
                        {{ $record?->file_name ?? 'Proses antrean latar belakang' }}
                    </p>
                </div>
            </div>

            {{-- Satu-satunya tombol untuk menutup modal --}}
            <button type="button" wire:click="close" aria-label="Tutup"
                class="shrink-0 w-8 h-8 rounded-full flex items-center justify-center
                       text-white/80 hover:text-white hover:bg-white/10 transition-colors cursor-pointer">
                <flux:icon.x-mark class="size-4" />
            </button>
        </div>
    </div>

    {{-- BODY --}}
    <div class="max-h-[70vh] overflow-y-auto px-5 py-4 space-y-4 text-xs">
        @if ($record)
            {{-- Status & Persentase --}}
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        @if ($record->status === 'pending')
                            <flux:badge size="sm" color="amber">Menunggu Worker</flux:badge>
                        @elseif ($record->status === 'processing')
                            <flux:badge size="sm" color="sky">Sedang Diproses</flux:badge>
                        @elseif ($record->status === 'completed')
                            <flux:badge size="sm" color="emerald">Selesai</flux:badge>
                        @elseif ($record->status === 'cancelled')
                            <flux:badge size="sm" color="zinc">Dibatalkan</flux:badge>
                        @else
                            <flux:badge size="sm" color="rose">Gagal</flux:badge>
                        @endif
                        <span class="text-[11px] text-slate-500 dark:text-zinc-400">
                            {{ $record->processed_rows }} / {{ $record->total_rows }} baris
                        </span>
                    </div>
                    <span class="text-sm font-bold tabular-nums text-slate-900 dark:text-white">
                        {{ $percent }}%
                    </span>
                </div>

                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-zinc-800">
                    <div class="h-full rounded-full transition-all duration-500
                                {{ $record->status === 'failed' ? 'bg-rose-500' : ($record->status === 'completed' ? 'bg-emerald-500' : ($record->status === 'cancelled' ? 'bg-slate-400' : 'bg-sky-500')) }}"
                        style="width: {{ $percent }}%">
                    </div>
                </div>

                @if ($isRunning && ! $confirmingCancel)
                    <p class="text-[11px] text-slate-500 dark:text-zinc-400">
                        Anda dapat menutup jendela ini — proses import akan tetap berjalan di latar belakang.
                    </p>
                @endif
            </div>

            {{-- Konfirmasi Pembatalan --}}
            @if ($confirmingCancel && $isRunning)
                <div class="rounded-2xl border border-rose-200 bg-rose-50/70 p-3.5 space-y-3 dark:border-rose-900/60 dark:bg-rose-950/30">
                    <div class="flex items-start gap-2">
                        <flux:icon.exclamation-triangle class="size-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-semibold text-rose-900 dark:text-rose-200">
                                Batalkan proses import?
                            </div>
                            <p class="mt-0.5 text-[11px] text-rose-700/90 dark:text-rose-300/80">
                                Pilih perlakuan untuk data santri yang sudah sempat masuk:
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-2.5 transition {{ $cancelMode === 'keep' ? 'border-sky-400 bg-white dark:border-sky-600 dark:bg-zinc-900' : 'border-rose-200/80 bg-white/60 dark:border-rose-900/40 dark:bg-zinc-900/40' }}">
                            <input type="radio" wire:model.live="cancelMode" value="keep" class="mt-0.5 text-sky-600 focus:ring-sky-500" />
                            <div>
                                <div class="font-semibold text-slate-900 dark:text-white">
                                    Simpan data yang sudah masuk
                                </div>
                                <div class="text-[10.5px] text-slate-500 dark:text-zinc-400">
                                    Sisa antrean dihentikan; {{ $record->created_count }} santri baru &amp; {{ $record->updated_count }} pembaruan tetap dipertahankan.
                                </div>
                            </div>
                        </label>

                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-2.5 transition {{ $cancelMode === 'rollback' ? 'border-rose-500 bg-white dark:border-rose-600 dark:bg-zinc-900' : 'border-rose-200/80 bg-white/60 dark:border-rose-900/40 dark:bg-zinc-900/40' }}">
                            <input type="radio" wire:model.live="cancelMode" value="rollback" class="mt-0.5 text-rose-600 focus:ring-rose-500" />
                            <div>
                                <div class="font-semibold text-rose-700 dark:text-rose-300">
                                    Hapus data baru yang sudah masuk (Rollback)
                                </div>
                                <div class="text-[10.5px] text-slate-500 dark:text-zinc-400">
                                    Sisa antrean dihentikan dan santri baru yang dibuat dari proses ini akan dihapus permanen.
                                </div>
                            </div>
                        </label>
                    </div>
                </div>
            @endif

            {{-- Ringkasan Angka --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3 text-center dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <div class="text-lg font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                        {{ $record->created_count }}
                    </div>
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">
                        Baru
                    </div>
                </div>

                <div class="rounded-2xl border border-sky-200 bg-sky-50/70 p-3 text-center dark:border-sky-900/50 dark:bg-sky-950/30">
                    <div class="text-lg font-bold tabular-nums text-sky-600 dark:text-sky-400">
                        {{ $record->updated_count }}
                    </div>
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-400">
                        Diperbarui
                    </div>
                </div>

                <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-3 text-center dark:border-amber-900/50 dark:bg-amber-950/30">
                    <div class="text-lg font-bold tabular-nums text-amber-600 dark:text-amber-400">
                        {{ $record->skipped_count }}
                    </div>
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">
                        Dilewati
                    </div>
                </div>

                <div class="rounded-2xl border border-rose-200 bg-rose-50/70 p-3 text-center dark:border-rose-900/50 dark:bg-rose-950/30">
                    <div class="text-lg font-bold tabular-nums text-rose-600 dark:text-rose-400">
                        {{ $record->failed_count }}
                    </div>
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-rose-700 dark:text-rose-400">
                        Gagal
                    </div>
                </div>
            </div>

            {{-- Detail Error jika ada --}}
            @if (! empty($record->failures))
                <div class="rounded-2xl border border-rose-200 bg-rose-50/60 p-3 space-y-1.5 max-h-40 overflow-y-auto dark:border-rose-900/50 dark:bg-rose-950/20">
                    <p class="text-[10.5px] font-semibold uppercase tracking-wider text-rose-700 dark:text-rose-400">
                        Detail Kegagalan
                    </p>
                    @foreach ($record->failures as $fail)
                        <div class="flex items-start gap-1.5 text-[11px] text-rose-700 dark:text-rose-300">
                            @if (! empty($fail['row']))
                                <span class="font-mono shrink-0">Baris {{ $fail['row'] }}:</span>
                            @endif
                            <span>{{ $fail['reason'] ?? 'Terjadi kesalahan.' }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        @else
            <p class="py-6 text-center text-slate-500 dark:text-zinc-400">
                Belum ada riwayat proses import.
            </p>
        @endif
    </div>

    {{-- FOOTER --}}
    @if ($isRunning)
        <div class="shrink-0 flex flex-wrap items-center justify-end gap-2 px-5 py-3 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
            @if (! $confirmingCancel)
                <button type="button" wire:click="requestCancel"
                    class="mr-auto px-4 py-1.5 text-[12px] font-medium rounded-full text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 hover:bg-rose-100 dark:hover:bg-rose-900/50 transition cursor-pointer">
                    Batalkan Import
                </button>
            @else
                <button type="button" wire:click="dismissCancel"
                    class="px-4 py-1.5 text-[12px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition cursor-pointer">
                    Lanjutkan Import
                </button>
                <button type="button" wire:click="confirmCancel" wire:loading.attr="disabled" wire:target="confirmCancel"
                    class="px-4 py-1.5 text-[12px] font-medium rounded-full text-white {{ $cancelMode === 'rollback' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-sky-600 hover:bg-sky-700' }} disabled:opacity-60 transition cursor-pointer">
                    <span wire:loading.remove wire:target="confirmCancel">
                        {{ $cancelMode === 'rollback' ? 'Batalkan & Hapus Data' : 'Batalkan & Simpan Data' }}
                    </span>
                    <span wire:loading wire:target="confirmCancel">Memproses…</span>
                </button>
            @endif
        </div>
    @endif
</flux:modal>