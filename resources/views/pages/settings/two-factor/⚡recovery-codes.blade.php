<?php

use Flux\Flux;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public array $recoveryCodes = [];

    public function viewRecoveryCodes(): void
    {
        $this->loadRecoveryCodes();
    }

    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();

        if (filled($this->recoveryCodes)) {
            Flux::toast(variant: 'success', text: 'Kode pemulihan baru berhasil dibuat.');
        }
    }

    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();

        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true) ?? [];
            } catch (Exception) {
                $this->addError('recoveryCodes', 'Gagal memuat kode pemulihan. Silakan coba lagi.');

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div
    class="overflow-hidden rounded-xl border border-slate-200/80 bg-slate-50/70 dark:border-slate-700/80 dark:bg-slate-800/40"
    wire:cloak
    x-data="{
        showRecoveryCodes: false,
        copied: false,
        async copyAll(codes) {
            const text = codes.join('\n');
            try {
                await navigator.clipboard.writeText(text);
            } catch (_) {
                const area = document.createElement('textarea');
                area.value = text;
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                document.body.removeChild(area);
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 1800);
        }
    }"
>
    <div class="space-y-3 p-4">
        <div class="flex items-start gap-3">
            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300">
                <flux:icon.key class="size-4" />
            </div>
            <div class="min-w-0">
                <h4 class="text-xs font-bold text-slate-900 dark:text-white">Kode Pemulihan 2FA</h4>
                <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500 dark:text-slate-400">
                    Simpan kode ini di tempat yang aman untuk masuk kembali jika Anda kehilangan akses ke perangkat autentikator.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button
                x-show="!showRecoveryCodes"
                size="sm"
                icon="eye"
                icon:variant="outline"
                variant="outline"
                wire:click="viewRecoveryCodes"
                @click="showRecoveryCodes = true"
                aria-expanded="false"
                aria-controls="recovery-codes-section"
                class="cursor-pointer">
                Lihat Kode Pemulihan
            </flux:button>

            <flux:button
                x-show="showRecoveryCodes"
                x-cloak
                size="sm"
                icon="eye-slash"
                icon:variant="outline"
                variant="outline"
                @click="showRecoveryCodes = false"
                aria-expanded="true"
                aria-controls="recovery-codes-section"
                class="cursor-pointer">
                Sembunyikan Kode
            </flux:button>

            @if (filled($recoveryCodes))
                <button
                    type="button"
                    x-show="showRecoveryCodes"
                    x-cloak
                    @click="copyAll(@js($recoveryCodes))"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                    <flux:icon.document-duplicate x-show="!copied" class="size-3.5" />
                    <flux:icon.check x-show="copied" x-cloak class="size-3.5 text-emerald-500" />
                    <span x-text="copied ? 'Semua Disalin' : 'Salin Semua'"></span>
                </button>

                <flux:button
                    x-show="showRecoveryCodes"
                    x-cloak
                    size="sm"
                    icon="arrow-path"
                    variant="filled"
                    wire:click="regenerateRecoveryCodes"
                    wire:confirm="Buat ulang kode pemulihan? Seluruh kode lama akan hangus dan tidak bisa dipakai lagi."
                    wire:loading.attr="disabled"
                    wire:target="regenerateRecoveryCodes"
                    class="cursor-pointer">
                    Buat Ulang Kode
                </flux:button>
            @endif
        </div>

        <div
            x-show="showRecoveryCodes"
            x-cloak
            x-transition
            id="recovery-codes-section"
            x-bind:aria-hidden="!showRecoveryCodes"
            class="space-y-2.5 pt-1"
        >
            @error('recoveryCodes')
                <flux:callout variant="danger" icon="x-circle" :heading="$message" />
            @enderror

            @if (filled($recoveryCodes))
                <div
                    class="grid grid-cols-1 gap-1.5 rounded-xl border border-slate-200 bg-white p-3.5 font-mono text-xs text-slate-800 sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                    role="list"
                    aria-label="Daftar kode pemulihan"
                >
                    @foreach ($recoveryCodes as $code)
                        <div
                            wire:key="recovery-code-{{ $loop->index }}"
                            role="listitem"
                            wire:loading.class="opacity-50 animate-pulse"
                            class="select-all rounded-lg bg-slate-50 px-2.5 py-1.5 text-center tracking-wider dark:bg-slate-800/70"
                        >
                            {{ $code }}
                        </div>
                    @endforeach
                </div>

                <p class="text-[10.5px] leading-relaxed text-slate-500 dark:text-slate-400">
                    Setiap kode hanya berlaku untuk <strong>satu kali pakai</strong> dan akan otomatis terhapus setelah digunakan.
                </p>
            @else
                <div wire:loading.flex wire:target="viewRecoveryCodes"
                    class="items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-white/70 py-6 text-xs text-slate-500 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-400">
                    <flux:icon.loading variant="mini" />
                    <span>Memuat kode pemulihan…</span>
                </div>
            @endif
        </div>
    </div>
</div>