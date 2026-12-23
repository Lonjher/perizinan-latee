<?php

use App\Enums\RegulationStatus;
use App\Models\SantriPermission;
use Flux\Flux;
use Livewire\Component;

new class extends Component {
    public ?int $permissionId = null;

    public string $santriName = '';

    public string $tp_to_p_date = '';

    public function load(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $permission = SantriPermission::query()->with('santri:id,name')->findOrFail($id);
        $this->permissionId = $permission->id;
        $this->santriName = $permission->santri?->name ?? '—';
        $this->tp_to_p_date = $permission->tp_to_p_date?->toDateString() ?? now()->toDateString();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'tp_to_p_date' => ['required', 'date'],
        ], [
            'tp_to_p_date.required' => 'Tanggal kembali santri wajib diisi.',
        ]);

        try {
            $permission = SantriPermission::query()->findOrFail($this->permissionId);
            $permission->update([
                'tp_to_p_date' => $validated['tp_to_p_date'],
                'regulation_status' => RegulationStatus::SELESAI(),
            ]);

            Flux::toast(text: 'Izin berhasil diselesaikan dan tanggal kembali tercatat.', variant: 'success');

            $this->dispatch('permission-saved');
            $this->dispatch('close-finish-permission');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal menyelesaikan izin.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-finish-permission.window="show = true; $wire.load($event.detail.id)"
    x-on:close-finish-permission.window="show = false"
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

                <div class="shrink-0 bg-gradient-to-r from-emerald-600 to-emerald-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.check-circle class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Selesaikan Izin</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Catat tanggal kepulangan santri ke pondok</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3">
                        <div wire:loading wire:target="load" class="h-14 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>

                        <div wire:loading.remove wire:target="load" class="space-y-3">
                            <p class="text-xs text-slate-600 dark:text-zinc-300">
                                Konfirmasi kepulangan untuk santri <span class="font-bold text-slate-900 dark:text-white">{{ $santriName }}</span>.
                            </p>
                            <flux:input type="date" wire:model="tp_to_p_date" label="Tanggal Kembali ke Pondok" required size="sm" />
                        </div>
                    </div>

                    <div class="shrink-0 flex items-center justify-end gap-2 px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save,load"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 transition">
                            Konfirmasi Selesai
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>