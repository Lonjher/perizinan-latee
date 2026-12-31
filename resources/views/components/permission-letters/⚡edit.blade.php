<?php

use App\Livewire\Forms\PermissionLetterForm;
use App\Models\PermissionLetter;
use App\Services\PermissionLetterService;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    public PermissionLetterForm $form;

    public string $santriName = '';

    public string $santriNis = '';

    public string $institutionName = '';

    public function load(int $id): void
    {
        $this->resetValidation();

        $letter = PermissionLetter::query()
            ->with([
                'formalInstitution:id,name',
                'permission.santri:id,name,nis',
            ])
            ->findOrFail($id);

        $this->authorize('update', $letter);

        $this->form->setLetter($letter);
        $this->santriName = $letter->permission?->santri?->name ?? '—';
        $this->santriNis = $letter->permission?->santri?->nis ?? '—';
        $this->institutionName = $letter->formalInstitution?->name ?? '—';
    }

    public function save(PermissionLetterService $service): void
    {
        $letter = $this->form->letter
            ? PermissionLetter::query()->findOrFail($this->form->letter->getKey())
            : null;

        abort_unless($letter !== null, 404);
        $this->authorize('update', $letter);

        try {
            $this->form->save($service);

            Flux::toast(text: 'Surat izin berhasil diperbarui.', variant: 'success');

            $this->dispatch('letter-saved');
            $this->dispatch('close-edit-letter');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal memperbarui surat izin.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-letter.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-letter.window="show = false"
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
                class="flex max-h-[92vh] w-full sm:max-w-lg flex-col overflow-hidden bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl border border-slate-200 dark:border-zinc-700"
                @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-emerald-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.pencil-square class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Ubah Surat Izin</h3>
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
                            <div class="h-12 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-10 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <div wire:loading.remove wire:target="load" class="space-y-3.5">
                            <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/50 px-3 py-2.5 dark:border-emerald-900/50 dark:bg-emerald-950/20">
                                <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                    Lembaga Formal (Otomatis dari Data Santri)
                                </div>
                                <div class="mt-0.5 text-xs font-semibold text-slate-900 dark:text-white">
                                    {{ $institutionName }}
                                </div>
                            </div>

                            <flux:input type="date" wire:model="form.effective_date" label="Tanggal Berlaku Surat" required size="sm"
                                description="Secara default berlaku 1 hari sesuai tanggal yang dipilih." />

                            <label class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 dark:border-zinc-700 px-3 py-2.5 cursor-pointer select-none">
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 dark:text-white">Status Surat Valid</div>
                                    <div class="text-[10px] text-slate-500 dark:text-zinc-400">Nonaktifkan jika surat dicabut atau tidak berlaku</div>
                                </div>
                                <div class="relative shrink-0">
                                    <input type="checkbox" wire:model.live="form.status" class="sr-only peer" />
                                    <div class="h-5 w-9 rounded-full bg-slate-300 dark:bg-zinc-600 transition-colors peer-checked:bg-emerald-600"></div>
                                    <div class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></div>
                                </div>
                            </label>
                            @error('form.status')
                                <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                            @error('status')
                                <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                            @error('form.santri_permission_id')
                                <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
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