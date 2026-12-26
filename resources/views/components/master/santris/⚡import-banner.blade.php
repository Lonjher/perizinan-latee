<?php

use App\Models\SantriImport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public bool $wasRunning = false;

    public function mount(): void
    {
        $this->wasRunning = $this->activeImport !== null;
    }

    #[On('santri-import-started')]
    #[On('santri-imported')]
    public function syncStatus(): void
    {
        unset($this->activeImport);

        $isRunning = $this->activeImport !== null;
        if ($this->wasRunning && ! $isRunning) {
            $this->dispatch('santri-imported');
        }

        $this->wasRunning = $isRunning;
    }

    public function pollBanner(): void
    {
        unset($this->activeImport);

        if ($this->activeImport === null && $this->wasRunning) {
            $this->wasRunning = false;
            $this->dispatch('santri-imported');
        }
    }

    #[Computed]
    public function activeImport(): ?SantriImport
    {
        return SantriImport::query()
            ->whereIn('status', ['pending', 'processing'])
            ->latest()
            ->first();
    }
};
?>

<div>
    @if ($this->activeImport)
        <div wire:poll.2s="pollBanner"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-sky-200 bg-sky-50/80 px-4 py-3 text-xs text-sky-900 shadow-sm dark:border-sky-900/60 dark:bg-sky-950/40 dark:text-sky-200">
            <div class="flex items-center gap-2.5 min-w-0">
                <svg class="animate-spin size-4 shrink-0 text-sky-600 dark:text-sky-400" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                    <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                </svg>
                <div class="min-w-0">
                    <span class="font-semibold">Import santri sedang berjalan</span>
                    <span class="text-sky-700/90 dark:text-sky-300/80">
                        — {{ $this->activeImport->processed_rows }} / {{ $this->activeImport->total_rows }} baris ({{ $this->activeImport->progressPercent() }}%)
                    </span>
                </div>
            </div>

            <button type="button" x-data
                x-on:click="$dispatch('open-import-progress', { importId: {{ $this->activeImport->id }} })"
                class="shrink-0 px-3 py-1.5 rounded-full bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-medium transition cursor-pointer">
                Lihat Progres
            </button>
        </div>
    @endif
</div>