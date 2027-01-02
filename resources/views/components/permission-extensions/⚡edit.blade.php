<?php

use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Flux\Flux;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public ?int $extensionId = null;

    public string $santriName = '';

    public string $santriNis = '';

    public int $renewalCycle = 1;

    public ?string $last_previous_permission_date = null;

    public ?string $last_new_permission_date = null;

    public ?string $applicant_name = null;

    public string $submission_method = '';

    public ?string $reason = null;

    public ?string $attachment = null;

    public ?TemporaryUploadedFile $newAttachment = null;

    public bool $removeExistingAttachment = false;

    public bool $is_due = false;

    public function load(int $id): void
    {
        $this->resetValidation();

        $extension = PermissionExtension::query()
            ->with(['permission.santri:id,name,nis'])
            ->findOrFail($id);
        $this->authorize('update', $extension);

        $this->extensionId = $extension->id;
        $this->santriName = $extension->permission?->santri?->name ?? '—';
        $this->santriNis = $extension->permission?->santri?->nis ?? '—';
        $this->renewalCycle = (int) $extension->renewal_cycle;
        $this->last_previous_permission_date = $extension->last_previous_permission_date?->toDateString();
        $this->last_new_permission_date = $extension->last_new_permission_date?->toDateString();
        $this->applicant_name = $extension->applicant_name;
        $this->submission_method = (string) $extension->submission_method;
        $this->reason = $extension->reason;
        $this->attachment = $extension->attachment;
        $this->newAttachment = null;
        $this->removeExistingAttachment = false;
        $this->is_due = (bool) $extension->is_due;
    }

    public function removeAttachment(): void
    {
        if ($this->newAttachment) {
            $this->newAttachment = null;
            $this->resetValidation('newAttachment');
            return;
        }

        $this->removeExistingAttachment = true;
    }

    public function save(): void
    {
        $newPath = null;

        try {
            $validated = $this->validate([
                'last_new_permission_date' => array_filter([
                    'required',
                    'date',
                    $this->last_previous_permission_date ? 'after_or_equal:' . $this->last_previous_permission_date : null,
                ]),
                'applicant_name' => ['nullable', 'string', 'max:255'],
                'submission_method' => ['required', 'string', 'max:255'],
                'reason' => ['nullable', 'string', 'max:255'],
                'newAttachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'is_due' => ['required', 'boolean'],
            ], [
                'newAttachment.image' => 'Lampiran harus berupa file gambar.',
                'newAttachment.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
                'newAttachment.max' => 'Ukuran gambar maksimal 2 MB.',
            ]);

            unset($validated['newAttachment']);

            $extension = PermissionExtension::query()
                ->with('permission')
                ->findOrFail($this->extensionId);
            $this->authorize('update', $extension);
            $oldAttachment = $extension->attachment;

            if ($this->newAttachment) {
                $newPath = $this->newAttachment->store('permission-extensions', 'public');
                $validated['attachment'] = $newPath;
            } elseif ($this->removeExistingAttachment) {
                $validated['attachment'] = null;
            }

            DB::transaction(function () use ($extension, &$validated): void {
                $permission = SantriPermission::query()
                    ->whereKey($extension->santri_permission_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedExtension = PermissionExtension::query()
                    ->whereKey($extension->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->authorize('update', $lockedExtension);

                $latestCycle = PermissionExtension::query()
                    ->where('santri_permission_id', $permission->getKey())
                    ->max('renewal_cycle');
                $newDeadline = CarbonImmutable::parse($validated['last_new_permission_date'])->startOfDay();
                $dateChanged = ! $newDeadline->equalTo($lockedExtension->last_new_permission_date->copy()->startOfDay());
                $isLatest = (int) $latestCycle === (int) $lockedExtension->renewal_cycle;

                if ($dateChanged && $isLatest) {
                    $isDue = $newDeadline->lessThan(CarbonImmutable::today()->startOfDay());
                    $validated['is_due'] = $isDue;
                    $permission->update([
                        'effective_end_date' => $newDeadline,
                        'is_due' => $isDue,
                        'regulation_status' => $isDue
                            ? \App\Enums\RegulationStatus::KADALUARSA()
                            : \App\Enums\RegulationStatus::AKTIF(),
                    ]);

                    if ($isDue) {
                        PermissionLetter::query()
                            ->where('santri_permission_id', $permission->getKey())
                            ->where('status', true)
                            ->update(['status' => false]);
                    } else {
                        $letter = PermissionLetter::query()
                            ->where('santri_permission_id', $permission->getKey())
                            ->where('status', true)
                            ->latest('effective_date')
                            ->latest('id')
                            ->lockForUpdate()
                            ->first();

                        $letter?->update([
                            'effective_date' => $lockedExtension->created_at?->toDateString() ?? now()->toDateString(),
                        ]);
                    }
                }

                $lockedExtension->update($validated);
            });

            if (($newPath || $this->removeExistingAttachment) && $oldAttachment) {
                Storage::disk('public')->delete($oldAttachment);
            }

            Flux::toast(text: 'Data perpanjangan berhasil diperbarui.', variant: 'success');

            $this->dispatch('extension-saved');
            $this->dispatch('permission-saved');
            $this->dispatch('close-edit-extension');
        } catch (ValidationException $e) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            report($e);
            Flux::toast(text: 'Gagal memperbarui perpanjangan.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-extension.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-extension.window="show = false"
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
                class="flex max-h-[92vh] w-full sm:max-w-xl flex-col overflow-hidden bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-indigo-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.pencil-square class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Ubah Perpanjangan ke-{{ $renewalCycle }}</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">{{ $santriName }} · {{ $santriNis }}</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-3.5 space-y-3.5">
                        <div wire:loading wire:target="load" class="space-y-3 py-2">
                            <div class="h-10 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-20 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <div wire:loading.remove wire:target="load" class="space-y-3.5">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <flux:input type="date" wire:model="last_previous_permission_date" label="Tanggal Akhir Sebelumnya" disabled size="sm" />
                                <flux:input type="date" wire:model="last_new_permission_date" label="Tanggal Akhir Baru" required size="sm" />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <flux:select wire:model="submission_method" label="Metode Pengajuan" required size="sm">
                                    <flux:select.option value="">Pilih metode...</flux:select.option>
                                    <flux:select.option value="langsung">Langsung</flux:select.option>
                                    <flux:select.option value="whatsapp">WhatsApp</flux:select.option>
                                    <flux:select.option value="telepon">Telepon</flux:select.option>
                                </flux:select>
                                <flux:input wire:model="applicant_name" label="Nama Pemohon" maxlength="255" size="sm" />
                            </div>
                            
                            <flux:textarea wire:model="reason" label="Alasan Perpanjangan" rows="3" maxlength="255" />

                            <div class="space-y-1.5">
                                <label class="block text-xs font-medium text-slate-700 dark:text-zinc-300">
                                    Lampiran Bukti (Opsional)
                                </label>
                                <p class="text-[10px] text-slate-500 dark:text-zinc-400">
                                    Foto Surat Keterangan Dokter atau bukti pendukung lainnya (JPG/PNG/WEBP, maks. 2 MB).
                                </p>

                                @if ($newAttachment && str_starts_with($newAttachment->getMimeType(), 'image/'))
                                    <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800/50 p-2">
                                        <img src="{{ $newAttachment->temporaryUrl() }}" alt="Preview lampiran baru"
                                            class="max-h-48 w-full rounded-lg object-contain bg-white dark:bg-zinc-900" />
                                        <div class="mt-2 flex items-center justify-between gap-2 text-[10px] text-slate-600 dark:text-zinc-300">
                                            <span class="truncate">{{ $newAttachment->getClientOriginalName() }} (baru)</span>
                                            <button type="button" wire:click="removeAttachment"
                                                class="shrink-0 font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400">
                                                Batal Ganti
                                            </button>
                                        </div>
                                    </div>
                                @elseif ($attachment && ! $removeExistingAttachment)
                                    <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800/50 p-2">
                                        <a href="{{ \Illuminate\Support\Facades\Storage::url($attachment) }}" target="_blank" rel="noopener">
                                            <img src="{{ \Illuminate\Support\Facades\Storage::url($attachment) }}" alt="Lampiran saat ini"
                                                class="max-h-48 w-full rounded-lg object-contain bg-white dark:bg-zinc-900" />
                                        </a>
                                        <div class="mt-2 flex items-center justify-between gap-2 text-[10px]">
                                            <label class="cursor-pointer font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                                Ganti Gambar
                                                <input type="file" wire:model="newAttachment" accept="image/jpeg,image/png,image/webp" class="sr-only" />
                                            </label>
                                            <button type="button" wire:click="removeAttachment"
                                                class="font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400">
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
                                        <input type="file" wire:model="newAttachment" accept="image/jpeg,image/png,image/webp" class="sr-only" />
                                    </label>
                                @endif

                                <div wire:loading wire:target="newAttachment" class="text-[10px] text-sky-600 dark:text-sky-400">
                                    Mengunggah gambar...
                                </div>

                                @error('newAttachment')
                                    <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                @enderror
                            </div>

                            <label class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 dark:border-zinc-700 px-3 py-2.5 cursor-pointer select-none">
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 dark:text-white">Tandai Jatuh Tempo</div>
                                    <div class="text-[10px] text-slate-500 dark:text-zinc-400">Aktif jika telah melewati tanggal akhir baru</div>
                                </div>
                                <div class="relative shrink-0">
                                    <input type="checkbox" wire:model.live="is_due" class="sr-only peer" />
                                    <div class="h-5 w-9 rounded-full bg-slate-300 dark:bg-zinc-600 transition-colors peer-checked:bg-rose-600"></div>
                                    <div class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="shrink-0 flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save,load"
                            class="inline-flex items-center justify-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 transition">
                            <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                            <span wire:loading wire:target="save">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>