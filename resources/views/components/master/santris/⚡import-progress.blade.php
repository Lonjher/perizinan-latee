<?php

use App\Models\SantriImport;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public bool $show = false;

    public ?int $importId = null;

    public bool $notifiedDone = false;

    #[On('open-import-progress')]
    public function open(?int $importId = null): void
    {
        if ($importId) {
            $this->importId = $importId;
        } else {
            // Ambil import aktif terakhir, atau import terakhir secara umum
            $latest = SantriImport::query()
                ->whereIn('status', ['pending', 'processing'])
                ->latest()
                ->first()
                ?? SantriImport::query()->latest()->first();

            $this->importId = $latest?->id;
        }

        $this->notifiedDone = false;
        $this->show = true;
        unset($this->importRecord);
    }

    public function close(): void
    {
        $this->show = false;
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
            $this->dispatch('santri-imported');

            if ($record->status === 'completed') {
                Flux::toast(
                    text: "Import selesai: {$record->created_count} baru, {$record->updated_count} diperbarui.",
                    variant: 'success'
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

<div x-data x-effect="document.body.classList.toggle('overflow-hidden', $wire.show)"
    @if ($show && $isRunning) wire:poll.2s="pollProgress" @endif>
    <template x-teleport="body">
        <div x-show="$wire.show" x-transition.opacity x-cloak x-on:keydown.escape.window="$wire.close()"
            class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/50 backdrop-blur-[2px] font-sans"
            @click.self="$wire.close()">

            <div class="flex max-h-[90vh] w-full sm:max-w-lg flex-col overflow-hidden
                        bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                        border border-slate-200 dark:border-zinc-700"
                @click.stop>

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-indigo-600 px-5 py-3.5">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                @if ($isRunning)
                                    <svg class="animate-spin size-4 text-white" viewBox="0 0 24 24" fill="none">
                                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                                        <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                                    </svg>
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

                        <button type="button" wire:click="close" aria-label="Tutup"
                            class="shrink-0 w-8 h-8 rounded-full flex items-center justify-center
                                   text-white/80 hover:text-white hover:bg-white/10 transition-colors cursor-pointer">
                            <flux:icon.x-mark class="size-4" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4 text-xs">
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
                                            {{ $record->status === 'failed' ? 'bg-rose-500' : ($record->status === 'completed' ? 'bg-emerald-500' : 'bg-sky-500') }}"
                                    style="width: {{ $percent }}%">
                                </div>
                            </div>

                            @if ($isRunning)
                                <p class="text-[11px] text-slate-500 dark:text-zinc-400">
                                    Anda dapat menutup jendela ini — proses import akan tetap berjalan di latar belakang.
                                </p>
                            @endif
                        </div>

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
                <div class="shrink-0 flex items-center justify-end gap-2 px-5 py-3 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" wire:click="close"
                        class="px-4 py-1.5 text-[12px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition cursor-pointer">
                        {{ $isRunning ? 'Tutup (Tetap Berjalan)' : 'Tutup' }}
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>