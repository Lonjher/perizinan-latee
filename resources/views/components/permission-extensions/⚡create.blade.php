<?php

use App\Livewire\Forms\PermissionExtensionForm;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use App\Enums\RegulationStatus;

new class extends Component {
    use WithFileUploads;

    public PermissionExtensionForm $form;

    public ?TemporaryUploadedFile $attachmentFile = null;

    public string $search = '';

    public ?int $permissionId = null;

    public string $santriName = '';

    public string $santriNis = '';

    public ?string $currentEndDate = null;

    public function loadPermission(int $id): void
    {
        $this->resetValidation();
        $this->form->reset();
        $this->attachmentFile = null;

        $permission = SantriPermission::query()
            ->with(['santri:id,name,nis'])
            ->findOrFail($id);

        $this->authorize('create', [\App\Models\PermissionExtension::class, $permission]);

        $this->permissionId = $permission->id;
        $this->santriName = $permission->santri?->name ?? '—';
        $this->santriNis = $permission->santri?->nis ?? '—';
        $this->currentEndDate = ($permission->effective_end_date ?? $permission->last_date)?->toDateString();

        $this->form->initFromPermission($permission);
    }

    public function clearSelection(): void
    {
        $this->permissionId = null;
        $this->santriName = '';
        $this->santriNis = '';
        $this->currentEndDate = null;
        $this->search = '';
        $this->attachmentFile = null;
        $this->form->reset();
        $this->resetValidation();
    }

    public function removeAttachment(): void
    {
        $this->attachmentFile = null;
        $this->resetValidation('attachmentFile');
    }

    #[Computed]
    public function permissionSuggestions(): Collection
    {
        $keyword = trim($this->search);

        if (mb_strlen($keyword) < 2) {
            return new Collection();
        }

        return SantriPermission::query()
            ->with([
                'santri:id,name,nis,area_id,formal_institution_class_id',
                'santri.area:id,name',
                'santri.formalInstitutionClass:id,name',
            ])
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->where('regulation_status', RegulationStatus::AKTIF()->value)
            ->where(function ($query): void {
                $query->where('is_sick', false)
                    ->orWhereNull('is_sick')
                    ->orWhere('is_home', true);
            })
            ->whereHas('santri', function ($q) use ($keyword): void {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('nis', 'like', '%' . $keyword . '%');
            })
            ->latest()
            ->limit(8)
            ->get();
    }

    public function save(SantriPermissionService $service): void
    {
        if (! $this->permissionId) {
            Flux::toast(text: 'Pilih data perizinan santri terlebih dahulu.', variant: 'warning');
            return;
        }

        $storedPath = null;

        try {
            $this->validate([
                'attachmentFile' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ], [
                'attachmentFile.image' => 'Lampiran harus berupa file gambar.',
                'attachmentFile.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
                'attachmentFile.max' => 'Ukuran gambar maksimal 2 MB.',
            ]);

            if ($this->attachmentFile) {
                $storedPath = $this->attachmentFile->store('permission-extensions', 'public');
                $this->form->attachment = $storedPath;
            }

            $permission = SantriPermission::query()->findOrFail($this->permissionId);
            $this->authorize('create', [\App\Models\PermissionExtension::class, $permission]);
            $this->form->store($permission, $service);

            Flux::toast(text: 'Perpanjangan izin santri berhasil disimpan.', variant: 'success');

            $this->clearSelection();
            $this->dispatch('extension-saved');
            $this->dispatch('permission-saved');
            $this->dispatch('close-create-extension');
        } catch (ValidationException $e) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
                $this->form->attachment = null;
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
            }
            report($e);
            Flux::toast(text: 'Gagal menyimpan perpanjangan izin.', variant: 'danger');
        }
    }
};
?>

<div x-data="{
        show: false,
        step: 'search',
        open(detail) {
            this.show = true;
            if (detail && detail.permissionId) {
                this.step = 'form';
                $wire.loadPermission(detail.permissionId);
            } else {
                this.step = 'search';
                $wire.clearSelection();
                this.$nextTick(() => this.$refs.searchExtInput?.focus());
            }
        },
        close() {
            this.show = false;
        },
        selectPermission(id) {
            this.step = 'form';
            $wire.loadPermission(id);
        },
        backToSearch() {
            this.step = 'search';
            $wire.clearSelection();
            this.$nextTick(() => this.$refs.searchExtInput?.focus());
        }
    }"
    x-on:open-create-extension.window="open($event.detail)"
    x-on:close-create-extension.window="close()"
    x-on:keydown.escape.window="if (show) close()">

    <template x-teleport="body">
        <div x-show="show" x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 backdrop-blur-[2px]"
            @click.self="close()">

            {{-- STEP 1: CARI PERIZINAN SANTRI --}}
            <div x-show="show && step === 'search'"
                class="flex max-h-[88vh] w-full sm:max-w-md flex-col overflow-hidden bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-indigo-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.magnifying-glass class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Pilih Perizinan Santri</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Langkah 1 dari 2 · Cari santri yang akan diperpanjang</p>
                            </div>
                        </div>
                        <button type="button" @click="close()" class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <div class="p-4 space-y-3">
                    <div class="relative">
                        <input x-ref="searchExtInput" type="text" wire:model.live.debounce.250ms="search"
                            placeholder="Ketik nama atau NIS santri (min. 2 huruf)..."
                            class="w-full rounded-xl border border-slate-300 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800/70 pl-9 pr-9 py-2.5 text-xs text-slate-900 dark:text-white placeholder:text-slate-400 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 focus:outline-none transition" />
                        <flux:icon.magnifying-glass class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 size-4 text-slate-400" />
                    </div>

                    <div class="max-h-72 overflow-y-auto space-y-1.5 pr-0.5">
                        @if (mb_strlen(trim($search)) < 2)
                            <div class="py-8 text-center text-xs text-slate-500 dark:text-zinc-400">
                                Ketik minimal 2 karakter nama atau NIS untuk menampilkan daftar perizinan.
                            </div>
                        @else
                            @forelse ($this->permissionSuggestions as $perm)
                                <button type="button" wire:key="ext-perm-{{ $perm->id }}"
                                    @click="selectPermission({{ $perm->id }})"
                                    class="w-full flex items-center justify-between gap-3 rounded-xl border border-slate-200/80 dark:border-zinc-700/80 bg-white dark:bg-zinc-800/50 px-3 py-2.5 text-left hover:border-sky-400 hover:bg-sky-50/70 dark:hover:bg-sky-950/30 transition">
                                    <div class="min-w-0">
                                        <div class="truncate text-xs font-semibold text-slate-900 dark:text-white">
                                            {{ $perm->santri?->name ?? '—' }}
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                            <span class="font-mono">{{ $perm->santri?->nis ?? '—' }}</span>
                                            <span>·</span>
                                            <span>Akhir: {{ ($perm->effective_end_date ?? $perm->last_date)?->format('d/m/Y') ?? '—' }}</span>
                                        </div>
                                    </div>
                                    <flux:icon.chevron-right class="size-4 shrink-0 text-slate-300" />
                                </button>
                            @empty
                                <div class="py-8 text-center text-xs text-slate-500 dark:text-zinc-400">
                                    Data perizinan untuk "{{ $search }}" tidak ditemukan.
                                </div>
                            @endforelse
                        @endif
                    </div>
                </div>
            </div>

            {{-- STEP 2: FORM PERPANJANGAN --}}
            <div x-show="show && step === 'form'"
                class="flex max-h-[92vh] w-full sm:max-w-xl flex-col overflow-hidden bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-indigo-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <button type="button" @click="backToSearch()" aria-label="Kembali"
                                class="w-7 h-7 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center shrink-0 text-white transition-colors">
                                <flux:icon.arrow-left class="size-3.5" />
                            </button>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Ajukan Perpanjangan</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Perbarui batas akhir izin santri</p>
                            </div>
                        </div>
                        <button type="button" @click="close()" class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-3.5 space-y-3.5">
                        <div wire:loading wire:target="loadPermission" class="space-y-3 py-2">
                            <div class="h-14 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-10 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <div wire:loading.remove wire:target="loadPermission" class="space-y-3.5">
                            <div class="flex items-center justify-between gap-3 rounded-2xl border border-indigo-200/80 bg-indigo-50/60 p-3 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-slate-900 dark:text-white">{{ $santriName }}</div>
                                    <div class="mt-0.5 text-[10px] text-slate-600 dark:text-indigo-200/80">
                                        NIS: <span class="font-mono">{{ $santriNis }}</span>
                                        <span>·</span>
                                        Batas sebelumnya:
                                        <span class="font-semibold">
                                            {{ $currentEndDate ? \Illuminate\Support\Carbon::parse($currentEndDate)->format('d/m/Y') : '—' }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <flux:input type="date" wire:model="form.last_previous_permission_date" label="Tanggal Akhir Sebelumnya" disabled size="sm" />
                                <flux:input type="date" wire:model="form.last_new_permission_date" label="Tanggal Akhir Baru" required size="sm" />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <flux:input type="date" wire:model="form.submitted_at" label="Tanggal Pengajuan" size="sm" />
                                <flux:select wire:model="form.submission_method" label="Metode Pengajuan" required size="sm">
                                    <flux:select.option value="">Pilih metode...</flux:select.option>
                                    <flux:select.option value="langsung">Langsung</flux:select.option>
                                    <flux:select.option value="whatsapp">WhatsApp</flux:select.option>
                                    <flux:select.option value="telepon">Telepon</flux:select.option>
                                </flux:select>
                            </div>

                            <flux:input wire:model="form.applicant_name" label="Nama Pemohon" maxlength="255" size="sm" />

                            <flux:textarea wire:model="form.reason" label="Alasan Perpanjangan" rows="3" maxlength="255"
                                placeholder="Tuliskan alasan perpanjangan izin (maks. 255 karakter)..." />

                            <div class="space-y-1.5">
                                <label class="block text-xs font-medium text-slate-700 dark:text-zinc-300">
                                    Lampiran Bukti (Opsional)
                                </label>
                                <p class="text-[10px] text-slate-500 dark:text-zinc-400">
                                    Foto Surat Keterangan Dokter atau bukti pendukung lainnya (JPG/PNG/WEBP, maks. 2 MB).
                                </p>

                                @if ($attachmentFile && str_starts_with($attachmentFile->getMimeType(), 'image/'))
                                    <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800/50 p-2">
                                        <img src="{{ $attachmentFile->temporaryUrl() }}" alt="Preview lampiran"
                                            class="max-h-48 w-full rounded-lg object-contain bg-white dark:bg-zinc-900" />
                                        <div class="mt-2 flex items-center justify-between gap-2 text-[10px] text-slate-600 dark:text-zinc-300">
                                            <span class="truncate">{{ $attachmentFile->getClientOriginalName() }}</span>
                                            <button type="button" wire:click="removeAttachment"
                                                class="shrink-0 font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400">
                                                Hapus
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 dark:border-zinc-700 bg-slate-50/70 dark:bg-zinc-800/40 px-4 py-5 text-center hover:border-sky-400 hover:bg-sky-50/40 dark:hover:bg-sky-950/20 transition">
                                        <flux:icon.photo class="size-6 text-slate-400 dark:text-zinc-500 mb-1.5" />
                                        <span class="text-xs font-medium text-slate-700 dark:text-zinc-200">
                                            Pilih foto bukti perpanjangan
                                        </span>
                                        <span class="mt-0.5 text-[10px] text-slate-400">
                                            Klik untuk mengunggah gambar
                                        </span>
                                        <input type="file" wire:model="attachmentFile" accept="image/jpeg,image/png,image/webp" class="sr-only" />
                                    </label>
                                @endif

                                <div wire:loading wire:target="attachmentFile" class="text-[10px] text-sky-600 dark:text-sky-400">
                                    Mengunggah gambar...
                                </div>

                                @error('attachmentFile')
                                    <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="shrink-0 flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="close()"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save,loadPermission"
                            class="inline-flex items-center justify-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 transition">
                            <span wire:loading.remove wire:target="save">Simpan Perpanjangan</span>
                            <span wire:loading wire:target="save">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>