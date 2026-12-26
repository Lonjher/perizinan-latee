<?php

use App\Services\ImpersonationService;
use Livewire\Component;

new class extends Component {
    public function isImpersonating(): bool
    {
        return app(ImpersonationService::class)->isImpersonating();
    }
}; ?>

@php
    $impersonating = $this->isImpersonating();
@endphp

<section class="rounded-2xl border border-rose-200/80 bg-rose-50/50 p-4 shadow-sm sm:p-5 dark:border-rose-900/60 dark:bg-rose-950/20">
    <header class="flex items-center gap-2">
        <flux:icon.exclamation-triangle class="size-4 text-rose-600 dark:text-rose-400" />
        <h3 class="text-[11px] font-semibold uppercase tracking-wider text-rose-700 dark:text-rose-400">
            Zona Berbahaya
        </h3>
        <div class="h-px flex-1 bg-rose-200/80 dark:bg-rose-900/60"></div>
    </header>

    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="space-y-0.5">
            <h4 class="text-sm font-bold text-slate-900 dark:text-white">Hapus Akun</h4>
            <p class="text-xs leading-5 text-rose-900/80 dark:text-rose-200/80">
                @if ($impersonating)
                    Penghapusan akun dinonaktifkan selama mode Switch Akun aktif.
                @else
                    Setelah dihapus, seluruh data yang terkait dengan akun Anda akan hilang secara permanen.
                @endif
            </p>
        </div>

        @unless ($impersonating)
            <flux:modal.trigger name="confirm-user-deletion">
                <flux:button variant="danger" size="sm" icon="trash" data-test="delete-user-button"
                    class="w-full shrink-0 cursor-pointer sm:w-auto">
                    Hapus Akun
                </flux:button>
            </flux:modal.trigger>
        @endunless
    </div>

    @unless ($impersonating)
        <livewire:pages::settings.delete-user-modal wire:key="settings-delete-user-modal" />
    @endunless
</section>