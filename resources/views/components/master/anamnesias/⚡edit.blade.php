<?php

use App\Models\Anamnesia;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component {
    use \App\Livewire\Concerns\AuthorizesAdmin;

    public ?int $anamnesiaId = null;

    public string $name = '';

    public function load(int $id): void
    {
        $this->authorizeAdminOr('dok');

        $this->resetErrorBag();
        $this->resetValidation();

        $anamnesia = Anamnesia::query()->findOrFail($id);
        $this->anamnesiaId = $anamnesia->id;
        $this->name = $anamnesia->name;
    }

    public function save(): void
    {
        $this->authorizeAdminOr('dok');

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('anamnesias', 'name')
                    ->whereNull('deleted_at')
                    ->ignore($this->anamnesiaId),
            ],
        ], [
            'name.required' => 'Nama anamnesa wajib diisi.',
            'name.unique' => 'Anamnesa sudah terdaftar.',
        ]);

        try {
            $anamnesia = Anamnesia::query()->findOrFail($this->anamnesiaId);
            $anamnesia->update($validated);

            Flux::toast(text: 'Data anamnesa berhasil diperbarui.', variant: 'success');

            $this->reset(['anamnesiaId', 'name']);
            $this->resetValidation();
            $this->dispatch('anamnesia-saved');
            $this->dispatch('close-edit-anamnesia');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal memperbarui anamnesa.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-anamnesia.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-anamnesia.window="show = false"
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
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Ubah Anamnesa</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Perbarui nama keluhan atau diagnosis awal</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3">
                        <div wire:loading wire:target="load" class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                        <div wire:loading.remove wire:target="load">
                            <flux:input wire:model="name" label="Nama Anamnesa" placeholder="Contoh: Demam" required size="sm" />
                        </div>
                    </div>

                    {{-- FOOTER --}}
                    <div class="shrink-0 flex items-center justify-end gap-2
                                px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700
                                bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save,load"
                            class="inline-flex items-center justify-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 disabled:cursor-wait transition-all duration-150">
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