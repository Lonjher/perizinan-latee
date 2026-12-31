<?php

use App\Services\SantriImportService;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

new class extends Component {
    use \App\Livewire\Concerns\AuthorizesAdmin;

    use WithFileUploads;

    public $file;

    public ?string $tempFilePath = null;

    public ?string $originalFileName = null;

    public array $previewRows = [];

    public int $totalRows = 0;

    public int $validCount = 0;

    public int $errorCount = 0;

    public array $result = [];

    public bool $show = false;

    public bool $imported = false;

    #[On('open-import-santri')]
    public function open(): void
    {
        $this->authorizeAdmin();

        $this->cleanupTempFile();
        $this->reset(['file', 'previewRows', 'totalRows', 'validCount', 'errorCount', 'result', 'imported', 'originalFileName']);
        $this->resetErrorBag();
        $this->resetValidation();
        $this->show = true;
    }

    public function close(): void
    {
        $this->cleanupTempFile();
        $this->reset(['file', 'previewRows', 'totalRows', 'validCount', 'errorCount', 'result', 'imported', 'originalFileName']);
        $this->resetValidation();
        $this->show = false;
    }

    #[Computed]
    public function columnGuide(): array
    {
        return $this->service()->columnGuide();
    }

    public function downloadTemplate()
    {
        $spreadsheet = $this->service()->buildTemplate();
        $writer = new XlsxWriter($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'template-santri.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function updatedFile(): void
    {
        $this->authorizeAdmin();

        $this->cleanupTempFile();

        $this->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:4096',
        ], [
            'file.mimes' => 'File harus berformat .xlsx atau .xls.',
            'file.max' => 'Ukuran file maksimal 4 MB.',
        ]);

        $outcome = $this->service()->parseAndValidate($this->file);
        $this->imported = false;
        $this->result = [];

        if ($outcome['error']) {
            $this->reset(['previewRows', 'totalRows', 'validCount', 'errorCount', 'originalFileName']);
            $this->addError('file', $outcome['error']);
            return;
        }

        $rows = $outcome['rows'];
        $this->originalFileName = $this->file->getClientOriginalName();
        $this->totalRows = count($rows);
        $this->validCount = count(array_filter($rows, fn ($r) => $r['valid']));
        $this->errorCount = $this->totalRows - $this->validCount;

        // Simpan seluruh baris ke file JSON sementara (bukan di state Livewire)
        $this->tempFilePath = 'imports/santri-' . Str::uuid() . '.json';
        Storage::disk('local')->put($this->tempFilePath, json_encode($rows));

        // Tampilkan maksimal 50 baris untuk pratinjau (prioritaskan baris error)
        $errorRows = array_values(array_filter($rows, fn ($r) => ! $r['valid']));
        $validRows = array_values(array_filter($rows, fn ($r) => $r['valid']));
        $this->previewRows = array_slice(array_merge($errorRows, $validRows), 0, 50);
    }

    public function import(): void
    {
        $this->authorizeAdmin();

        try {
            if (! $this->tempFilePath || ! Storage::disk('local')->exists($this->tempFilePath)) {
                Flux::toast('File pratinjau sudah kedaluwarsa. Silakan unggah ulang file Excel.', variant: 'warning');
                $this->resetUpload();
                return;
            }

            $rows = json_decode(Storage::disk('local')->get($this->tempFilePath), true) ?? [];

            $import = $this->service()->dispatchImport(
                rows: $rows,
                userId: auth()->id(),
                fileName: $this->originalFileName,
                chunkSize: 100,
            );

            $this->close();

            Flux::toast('Import sedang diproses di latar belakang.', variant: 'info');
            $this->dispatch('open-import-progress', importId: $import->id);
            $this->dispatch('santri-import-started', importId: $import->id);
        } catch (\Throwable $e) {
            report($e);
            Flux::toast($e->getMessage(), variant: 'danger');
        }
    }

    public function resetUpload(): void
    {
        $this->cleanupTempFile();
        $this->reset(['file', 'previewRows', 'totalRows', 'validCount', 'errorCount', 'result', 'imported', 'originalFileName']);
        $this->resetValidation();
    }

    private function cleanupTempFile(): void
    {
        if ($this->tempFilePath && Storage::disk('local')->exists($this->tempFilePath)) {
            Storage::disk('local')->delete($this->tempFilePath);
        }

        $this->tempFilePath = null;
    }

    protected function service(): SantriImportService
    {
        return new SantriImportService();
    }
};
?>

<div x-data x-effect="document.body.classList.toggle('overflow-hidden', $wire.show)">
    <template x-teleport="body">

        <div x-show="$wire.show" x-transition.opacity x-cloak x-on:keydown.escape.window="$wire.close()"
            class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/50 backdrop-blur-[2px] font-sans"
            @click.self="$wire.close()">

            <div class="flex max-h-[92vh] w-full sm:max-w-2xl flex-col overflow-hidden
                        bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                        border border-slate-200 dark:border-zinc-700"
                @click.stop>

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-emerald-500 px-5 py-3.5">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.arrow-down-on-square class="size-4 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-semibold text-white leading-tight">
                                    Import Data Santri
                                </h3>
                                <p class="text-[12px] text-white/85 mt-0.5 leading-tight">
                                    Unggah file Excel (.xlsx / .xls) untuk menambah atau memperbarui data santri sekaligus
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
                <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4">

                    @if ($totalRows === 0 && ! $imported)
                        {{-- Sebelum Memulai --}}
                        <section class="space-y-3">
                            <header class="flex items-center gap-2">
                                <flux:icon.document-arrow-up class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                    Sebelum Memulai
                                </h4>
                                <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                            </header>

                            {{-- Expandable: Download Template --}}
                            <div x-data="{ open: false }"
                                class="rounded-2xl overflow-hidden border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/60 dark:bg-emerald-900/15">
                                <button type="button" @click="open = ! open"
                                    class="w-full flex items-center gap-2.5 px-4 py-2.5 hover:bg-emerald-100/60 dark:hover:bg-emerald-900/25 transition-colors text-left cursor-pointer">
                                    <div class="w-7 h-7 rounded-full bg-emerald-600/15 dark:bg-emerald-500/20 flex items-center justify-center shrink-0">
                                        <flux:icon.arrow-down-tray class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                    </div>
                                    <span class="flex-1 text-[12px] font-semibold text-emerald-800 dark:text-emerald-300">
                                        Unduh Template Excel
                                    </span>
                                    <flux:icon.chevron-down
                                        class="size-3.5 text-emerald-600 dark:text-emerald-400 transition-transform"
                                        x-bind:class="open ? 'rotate-180' : ''" />
                                </button>

                                <div x-show="open" x-collapse class="px-4 pb-4 pt-0.5 space-y-3">
                                    <p class="text-[11.5px] leading-relaxed text-emerald-700/90 dark:text-emerald-400/90">
                                        Unduh template Excel ini agar nama dan urutan kolom sesuai dengan yang diharapkan sistem. Anda juga dapat memakai file sendiri selama kolom wajib tersedia.
                                    </p>

                                    <button type="button" wire:click="downloadTemplate"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full text-[11.5px] font-medium text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm shadow-emerald-500/25 hover:scale-[1.02] active:scale-[0.97] transition-all duration-150 cursor-pointer">
                                        <flux:icon.arrow-down-tray class="size-3.5" />
                                        Unduh Template
                                    </button>
                                </div>
                            </div>

                            {{-- Expandable: Panduan Kolom --}}
                            <div x-data="{ open: false }"
                                class="rounded-2xl overflow-hidden border border-sky-200 dark:border-sky-800/60 bg-sky-50/60 dark:bg-sky-900/15">
                                <button type="button" @click="open = ! open"
                                    class="w-full flex items-center gap-2.5 px-4 py-2.5 hover:bg-sky-100/60 dark:hover:bg-sky-900/25 transition-colors text-left cursor-pointer">
                                    <div class="w-7 h-7 rounded-full bg-sky-600/15 dark:bg-sky-500/20 flex items-center justify-center shrink-0">
                                        <flux:icon.information-circle class="size-3.5 text-sky-600 dark:text-sky-400" />
                                    </div>
                                    <span class="flex-1 text-[12px] font-semibold text-sky-800 dark:text-sky-300">
                                        Panduan Kolom
                                    </span>
                                    <span class="shrink-0 px-2 py-0.5 rounded-full bg-sky-600/15 dark:bg-sky-500/20 text-[10px] font-semibold text-sky-700 dark:text-sky-400">
                                        {{ count($this->columnGuide) }} kolom
                                    </span>
                                    <flux:icon.chevron-down
                                        class="size-3.5 text-sky-600 dark:text-sky-400 transition-transform"
                                        x-bind:class="open ? 'rotate-180' : ''" />
                                </button>

                                <div x-show="open" x-collapse class="px-4 pb-4 pt-0.5">
                                    <table class="w-full text-[11.5px]">
                                        <thead>
                                            <tr class="text-left text-sky-700/80 dark:text-sky-400/80">
                                                <th class="pb-1.5 font-semibold">Kolom</th>
                                                <th class="pb-1.5 font-semibold w-20 text-center">Wajib</th>
                                                <th class="pb-1.5 font-semibold">Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-sky-200/60 dark:divide-sky-800/40 text-sky-900/90 dark:text-sky-200/90">
                                            @foreach ($this->columnGuide as $col)
                                                <tr>
                                                    <td class="py-1.5 font-mono font-semibold">{{ $col['column'] }}</td>
                                                    <td class="py-1.5 text-center">
                                                        @if ($col['required'])
                                                            <span class="inline-block px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-400 text-[10px] font-semibold">
                                                                Wajib
                                                            </span>
                                                        @else
                                                            <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-400 text-[10px] font-semibold">
                                                                Opsional
                                                            </span>
                                                        @endif
                                                    </td>
                                                    <td class="py-1.5">{!! $col['notes'] !!}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>

                                    <div class="mt-3 p-3 rounded-xl bg-sky-100/60 dark:bg-sky-900/25 border border-sky-200 dark:border-sky-800/60">
                                        <p class="text-[11px] leading-relaxed text-sky-800 dark:text-sky-300">
                                            <strong>Tips:</strong> Urutan kolom tidak harus sama persis dengan template — yang penting nama header kolom sesuai. Kolom tambahan yang tidak dikenali akan diabaikan.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        {{-- Upload File --}}
                        <section class="space-y-3">
                            <header class="flex items-center gap-2">
                                <flux:icon.arrow-up-tray class="size-3.5 text-sky-600 dark:text-sky-400" />
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                    Unggah File
                                </h4>
                                <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                            </header>

                            <div>
                                <label class="block cursor-pointer">
                                    <input type="file" wire:model="file" accept=".xlsx,.xls" class="sr-only" />
                                    <div class="flex flex-col items-center gap-2 p-6 rounded-2xl border-2 border-dashed border-slate-300 dark:border-zinc-600 hover:border-sky-500 dark:hover:border-sky-500 bg-slate-50 dark:bg-zinc-800/40 hover:bg-sky-50/50 dark:hover:bg-sky-900/10 transition-colors">
                                        <div wire:loading.remove wire:target="file">
                                            <div class="w-12 h-12 rounded-full bg-sky-100 dark:bg-sky-900/40 flex items-center justify-center mx-auto">
                                                <flux:icon.arrow-up-tray class="size-5 text-sky-600 dark:text-sky-400" />
                                            </div>
                                            <p class="mt-3 text-[13px] font-medium text-slate-700 dark:text-zinc-300 text-center">
                                                Klik untuk memilih file Excel
                                            </p>
                                            <p class="mt-1 text-[11px] text-slate-500 dark:text-zinc-400 text-center">
                                                Maks. 4 MB · .xlsx, .xls
                                            </p>
                                        </div>

                                        <div wire:loading wire:target="file" class="text-center">
                                            <svg class="animate-spin size-6 mx-auto text-sky-600" viewBox="0 0 24 24" fill="none">
                                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                                            </svg>
                                            <p class="mt-3 text-[12px] font-medium text-sky-600">Membaca file…</p>
                                        </div>
                                    </div>
                                </label>
                                @error('file')
                                    <p class="mt-2 flex items-center gap-1.5 text-[11px] text-rose-600 dark:text-rose-400">
                                        <flux:icon.exclamation-circle class="size-3 shrink-0" />
                                        {{ $message }}
                                    </p>
                                @enderror
                            </div>
                        </section>
                    @endif

                    {{-- Preview --}}
                    @if ($totalRows > 0 && ! $imported)
                        <section class="space-y-3">
                            <header class="flex items-center gap-2">
                                <flux:icon.table-cells class="size-3.5 text-sky-600 dark:text-sky-400" />
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                    Pratinjau Data
                                </h4>
                                <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                            </header>

                            <div class="flex flex-wrap gap-2">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 dark:bg-zinc-800 text-[11px] font-medium text-slate-700 dark:text-zinc-300">
                                    <flux:icon.queue-list class="size-3" />
                                    Total: {{ $totalRows }}
                                </span>
                                @if ($validCount > 0)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                        <flux:icon.check-circle class="size-3" />
                                        Valid: {{ $validCount }}
                                    </span>
                                @endif
                                @if ($errorCount > 0)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-rose-100 dark:bg-rose-900/30 text-[11px] font-medium text-rose-700 dark:text-rose-400">
                                        <flux:icon.exclamation-circle class="size-3" />
                                        Error: {{ $errorCount }}
                                    </span>
                                @endif
                            </div>

                            @if ($totalRows > count($previewRows))
                                <p class="text-[11px] text-slate-500 dark:text-zinc-400">
                                    Menampilkan {{ count($previewRows) }} dari {{ $totalRows }} baris (baris dengan error diprioritaskan di atas).
                                </p>
                            @endif

                            <div class="rounded-2xl border border-slate-200 dark:border-zinc-700 overflow-hidden">
                                <div class="max-h-80 overflow-auto">
                                    <table class="w-full text-[11.5px]">
                                        <thead class="sticky top-0 z-10 bg-slate-50 dark:bg-zinc-800 border-b border-slate-200 dark:border-zinc-700">
                                            <tr>
                                                <th class="px-3 py-2 text-left font-semibold text-slate-600 dark:text-zinc-300 w-10">#</th>
                                                <th class="px-3 py-2 text-left font-semibold text-slate-600 dark:text-zinc-300">NIS</th>
                                                <th class="px-3 py-2 text-left font-semibold text-slate-600 dark:text-zinc-300">Nama</th>
                                                <th class="px-3 py-2 text-left font-semibold text-slate-600 dark:text-zinc-300">Kelas / Asrama</th>
                                                <th class="px-3 py-2 text-left font-semibold text-slate-600 dark:text-zinc-300">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                                            @foreach ($previewRows as $row)
                                                <tr class="{{ $row['valid'] ? '' : 'bg-rose-50/50 dark:bg-rose-900/10' }}">
                                                    <td class="px-3 py-2 text-slate-500 dark:text-zinc-400 tabular-nums">{{ $row['row'] }}</td>
                                                    <td class="px-3 py-2 text-slate-700 dark:text-zinc-300 font-mono">{{ $row['data']['nis'] ?: '—' }}</td>
                                                    <td class="px-3 py-2 text-slate-700 dark:text-zinc-300 truncate max-w-40">{{ $row['data']['name'] ?: '—' }}</td>
                                                    <td class="px-3 py-2 text-slate-600 dark:text-zinc-400 truncate max-w-40">
                                                        {{ $row['data']['class_label'] ?? '—' }} · {{ $row['data']['area_label'] ?? '—' }}
                                                    </td>
                                                    <td class="px-3 py-2">
                                                        @if ($row['valid'])
                                                            @if ($row['action'] === 'update')
                                                                <span class="inline-flex items-center gap-1 text-sky-600 dark:text-sky-400 font-medium">
                                                                    <flux:icon.arrow-path class="size-3" />
                                                                    Perbarui
                                                                </span>
                                                            @else
                                                                <span class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
                                                                    <flux:icon.plus-circle class="size-3" />
                                                                    Baru
                                                                </span>
                                                            @endif
                                                        @else
                                                            <div class="space-y-0.5">
                                                                @foreach ($row['errors'] as $err)
                                                                    <div class="flex items-start gap-1 text-rose-600 dark:text-rose-400">
                                                                        <flux:icon.exclamation-circle class="size-3 shrink-0 mt-0.5" />
                                                                        <span>{{ $err }}</span>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <button type="button" wire:click="resetUpload"
                                class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-600 dark:text-zinc-400 hover:text-slate-800 dark:hover:text-zinc-200 underline underline-offset-2 transition-colors cursor-pointer">
                                <flux:icon.arrow-path class="size-3" />
                                Unggah file lain
                            </button>
                        </section>
                    @endif

                    {{-- Result --}}
                    @if ($imported)
                        <section class="space-y-3">
                            <header class="flex items-center gap-2">
                                <flux:icon.check-badge class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                    Hasil Import
                                </h4>
                                <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                            </header>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="p-4 rounded-2xl text-center bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/60">
                                    <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 tabular-nums">
                                        {{ $result['created'] }}
                                    </div>
                                    <div class="text-[10.5px] font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wide mt-0.5">
                                        Baru
                                    </div>
                                </div>
                                <div class="p-4 rounded-2xl text-center bg-sky-50 dark:bg-sky-900/20 border border-sky-200 dark:border-sky-800/60">
                                    <div class="text-2xl font-bold text-sky-600 dark:text-sky-400 tabular-nums">
                                        {{ $result['updated'] }}
                                    </div>
                                    <div class="text-[10.5px] font-semibold text-sky-700 dark:text-sky-400 uppercase tracking-wide mt-0.5">
                                        Diperbarui
                                    </div>
                                </div>
                                <div class="p-4 rounded-2xl text-center bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60">
                                    <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 tabular-nums">
                                        {{ $result['skipped'] }}
                                    </div>
                                    <div class="text-[10.5px] font-semibold text-amber-700 dark:text-amber-400 uppercase tracking-wide mt-0.5">
                                        Dilewati
                                    </div>
                                </div>
                                <div class="p-4 rounded-2xl text-center bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800/60">
                                    <div class="text-2xl font-bold text-rose-600 dark:text-rose-400 tabular-nums">
                                        {{ count($result['failed']) }}
                                    </div>
                                    <div class="text-[10.5px] font-semibold text-rose-700 dark:text-rose-400 uppercase tracking-wide mt-0.5">
                                        Gagal
                                    </div>
                                </div>
                            </div>

                            @if (! empty($result['failed']))
                                <div class="rounded-2xl border border-rose-200 dark:border-rose-800/60 bg-rose-50/50 dark:bg-rose-900/10 p-3 space-y-1">
                                    <p class="text-[10.5px] font-semibold uppercase tracking-wider text-rose-700 dark:text-rose-400">
                                        Detail Kegagalan
                                    </p>
                                    @foreach ($result['failed'] as $fail)
                                        <div class="flex items-start gap-1.5 text-[11px] text-rose-700 dark:text-rose-300">
                                            <span class="font-mono shrink-0">Baris {{ $fail['row'] }}:</span>
                                            <span class="truncate">{{ $fail['reason'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endif
                </div>

                {{-- FOOTER --}}
                <div class="shrink-0 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 px-5 py-3.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                    <button type="button" wire:click="close"
                        class="w-full sm:w-auto px-4 py-2 text-[12px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150 cursor-pointer">
                        {{ $imported ? 'Tutup' : 'Batal' }}
                    </button>

                    @if ($totalRows > 0 && ! $imported)
                        <button type="button" wire:click="import" wire:loading.attr="disabled" wire:target="import"
                            @disabled($errorCount > 0 || $validCount === 0)
                            title="{{ $errorCount > 0 ? 'Perbaiki semua error sebelum import' : '' }}"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 text-[12px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm shadow-emerald-500/20 disabled:opacity-60 disabled:cursor-not-allowed transition-all duration-150 cursor-pointer">
                            <span wire:loading.remove wire:target="import">Import Data</span>
                            <span wire:loading wire:target="import">Mengimpor…</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>