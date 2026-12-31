<?php

use App\Livewire\Forms\FormalInstitutionForm;
use App\Models\FormalInstitution;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    use \App\Livewire\Concerns\AuthorizesAdmin;

    public FormalInstitutionForm $form;

    public bool $loading = false;

    public function load(int $id): void
    {
        $this->authorizeAdmin();

        $this->resetErrorBag();
        $this->resetValidation();
        $this->form->reset();

        $institution = FormalInstitution::query()->findOrFail($id);
        $this->form->setInstitution($institution);
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        try {
            $this->form->save();

            Flux::toast(text: 'Lembaga formal berhasil diperbarui.', variant: 'success');

            $this->form->reset();
            $this->resetValidation();
            $this->dispatch('formal-institution-saved');
            $this->dispatch('close-edit-formal-institution');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal memperbarui lembaga formal.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-formal-institution.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-formal-institution.window="show = false"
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

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.pencil-square class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">
                                    Ubah Lembaga Formal
                                </h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                                    Perbarui informasi lembaga pendidikan formal
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center
                                   text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3">
                        {{-- Skeleton ringan saat data sedang dimuat --}}
                        <div wire:loading wire:target="load" class="space-y-3 py-2">
                            <div class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-20 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <section wire:loading.remove wire:target="load" class="space-y-2.5">
                            <header class="flex items-center gap-1.5">
                                <flux:icon.document-text class="size-3 text-sky-600 dark:text-sky-400" />
                                <h4 class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                    Informasi Lembaga
                                </h4>
                                <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                            </header>

                            <div class="grid grid-cols-1 gap-2.5">
                                <flux:input
                                    wire:model="form.name"
                                    label="Nama Lembaga"
                                    placeholder="Contoh: SMA Islam"
                                    required
                                    size="sm" />

                                <flux:input
                                    wire:model="form.slug"
                                    label="Slug (Opsional)"
                                    placeholder="Otomatis dari nama jika dikosongkan"
                                    size="sm" />

                                <flux:textarea
                                    wire:model="form.description"
                                    label="Keterangan"
                                    rows="3"
                                    placeholder="Keterangan singkat lembaga..." />

                                <flux:input
                                    wire:model="form.logo"
                                    label="Path / URL Logo (Opsional)"
                                    placeholder="images/logo-sma.webp"
                                    size="sm" />
                            </div>
                        </section>
                    </div>

                    {{-- FOOTER --}}
                    <div class="shrink-0 flex items-center justify-end gap-2
                                px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700
                                bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full
                                   text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800
                                   border border-slate-300 dark:border-zinc-600
                                   hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                            Batal
                        </button>

                        <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save,load"
                            class="inline-flex items-center justify-center gap-1.5
                                   px-4 py-1.5 text-[11px] font-medium rounded-full text-white
                                   bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 disabled:cursor-wait
                                   transition-all duration-150">
                            <svg wire:loading wire:target="save" class="animate-spin size-3" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25"/>
                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
                            </svg>
                            <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                            <span wire:loading wire:target="save">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>