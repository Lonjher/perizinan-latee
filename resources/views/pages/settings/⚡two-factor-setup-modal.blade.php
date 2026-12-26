<?php

use Flux\Flux;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public bool $requiresConfirmation;

    #[Locked]
    public string $qrCodeSvg = '';

    #[Locked]
    public string $manualSetupKey = '';

    public bool $showVerificationStep = false;

    public bool $setupComplete = false;

    public string $code = '';

    public function mount(bool $requiresConfirmation): void
    {
        $this->requiresConfirmation = $requiresConfirmation;
    }

    #[On('start-two-factor-setup')]
    public function startTwoFactorSetup(): void
    {
        if (auth()->user()->hasEnabledTwoFactorAuthentication()) {
            $this->dispatch('two-factor-enabled');
            Flux::modal('two-factor-setup-modal')->close();

            return;
        }

        $enableTwoFactorAuthentication = app(EnableTwoFactorAuthentication::class);
        $enableTwoFactorAuthentication(auth()->user());

        $this->loadSetupData();
    }

    private function loadSetupData(): void
    {
        $user = auth()->user()?->fresh();

        try {
            if (! $user || ! $user->two_factor_secret) {
                throw new Exception('Kunci setup 2FA tidak tersedia.');
            }

            $this->qrCodeSvg = $user->twoFactorQrCodeSvg();
            $this->manualSetupKey = decrypt($user->two_factor_secret);
        } catch (Exception) {
            $this->addError('setupData', 'Gagal memuat data setup 2FA. Silakan tutup dan coba kembali.');

            $this->reset('qrCodeSvg', 'manualSetupKey');
        }
    }

    public function showVerificationIfNecessary(): void
    {
        if ($this->requiresConfirmation) {
            $this->showVerificationStep = true;
            $this->resetErrorBag();

            return;
        }

        $this->closeModal();
        Flux::modal('two-factor-setup-modal')->close();
        $this->dispatch('two-factor-enabled');
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication): void
    {
        $this->validate(
            ['code' => ['required', 'string', 'size:6']],
            [
                'code.required' => 'Masukkan kode OTP 6 digit dari aplikasi autentikator.',
                'code.size' => 'Kode OTP harus terdiri dari 6 digit angka.',
            ],
        );

        $confirmTwoFactorAuthentication(auth()->user(), $this->code);

        $this->setupComplete = true;

        $this->closeModal();
        Flux::modal('two-factor-setup-modal')->close();

        $this->dispatch('two-factor-enabled');
    }

    public function resetVerification(): void
    {
        $this->reset('code', 'showVerificationStep');
        $this->resetErrorBag();
    }

    public function closeModal(): void
    {
        $this->reset(
            'code',
            'manualSetupKey',
            'qrCodeSvg',
            'showVerificationStep',
            'setupComplete',
        );

        $this->resetErrorBag();
    }

    #[Computed]
    public function modalConfig(): array
    {
        if ($this->setupComplete) {
            return [
                'title' => '2FA Berhasil Diaktifkan',
                'description' => 'Autentikasi dua faktor sudah aktif pada akun Anda.',
                'buttonText' => 'Tutup',
            ];
        }

        if ($this->showVerificationStep) {
            return [
                'title' => 'Verifikasi Kode Autentikasi',
                'description' => 'Masukkan 6 digit kode OTP yang tampil di aplikasi autentikator Anda.',
                'buttonText' => 'Konfirmasi',
            ];
        }

        return [
            'title' => 'Aktifkan Autentikasi Dua Faktor',
            'description' => 'Pindai QR code atau masukkan kunci manual ke aplikasi autentikator.',
            'buttonText' => 'Lanjutkan',
        ];
    }
}; ?>

<div>
    <flux:modal
        name="two-factor-setup-modal"
        class="w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-white p-0! dark:border-slate-700 dark:bg-slate-900"
        @close="closeModal"
    >
        {{-- Header Gradien --}}
        <div class="bg-gradient-to-r from-brand-700 to-teal-600 px-5 py-4 text-white">
            <div class="flex items-center gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/20 ring-1 ring-white/25">
                    @if ($showVerificationStep)
                        <flux:icon.shield-check class="size-4 text-white" />
                    @else
                        <flux:icon.qr-code class="size-4 text-white" />
                    @endif
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold leading-tight">{{ $this->modalConfig['title'] }}</h3>
                    <p class="mt-0.5 text-[11px] leading-snug text-white/85">{{ $this->modalConfig['description'] }}</p>
                </div>
            </div>
        </div>

        {{-- Body --}}
        <div class="space-y-5 p-5 text-xs">
            @if ($showVerificationStep)
                <div
                    class="flex flex-col items-center space-y-3"
                    x-data
                    x-init="$nextTick(() => $el.querySelector('input')?.focus())"
                >
                    <flux:otp
                        name="code"
                        wire:model="code"
                        length="6"
                        label="Kode OTP"
                        label:sr-only
                        class="mx-auto"
                    />

                    @error('code')
                        <p class="text-center text-[11.5px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center gap-2.5 pt-1">
                    <flux:button
                        variant="outline"
                        size="sm"
                        class="flex-1 cursor-pointer"
                        wire:click="resetVerification"
                    >
                        Kembali
                    </flux:button>

                    <flux:button
                        variant="primary"
                        size="sm"
                        class="flex-1 cursor-pointer bg-brand-700! text-white! hover:bg-brand-800! dark:bg-brand-400! dark:text-brand-950! dark:hover:bg-brand-300!"
                        wire:click="confirmTwoFactor"
                        wire:loading.attr="disabled"
                        wire:target="confirmTwoFactor"
                        x-bind:disabled="$wire.code.length < 6"
                    >
                        <span wire:loading.remove wire:target="confirmTwoFactor">Konfirmasi</span>
                        <span wire:loading wire:target="confirmTwoFactor">Memverifikasi…</span>
                    </flux:button>
                </div>
            @else
                @error('setupData')
                    <flux:callout variant="danger" icon="x-circle" :heading="$message" />
                @enderror

                {{-- Frame QR Code (latar putih solid agar selalu terbaca oleh scanner) --}}
                <div class="flex justify-center">
                    <div class="relative flex aspect-square w-60 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700">
                        @empty($qrCodeSvg)
                            <div class="flex flex-col items-center gap-2 text-slate-400">
                                <flux:icon.loading />
                                <span class="text-[11px]">Menyiapkan QR code…</span>
                            </div>
                        @else
                            <div class="flex h-full w-full items-center justify-center [&>svg]:h-full [&>svg]:w-full">
                                {!! $qrCodeSvg !!}
                            </div>
                        @endempty
                    </div>
                </div>

                {{-- Pemisah & Kunci Manual --}}
                <div class="space-y-2.5">
                    <div class="flex items-center gap-3">
                        <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                        <span class="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                            atau masukkan kunci secara manual
                        </span>
                        <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                    </div>

                    <div
                        x-data="{
                            copied: false,
                            async copy(key) {
                                try {
                                    await navigator.clipboard.writeText(key);
                                } catch (_) {
                                    const input = document.createElement('textarea');
                                    input.value = key;
                                    document.body.appendChild(input);
                                    input.select();
                                    document.execCommand('copy');
                                    document.body.removeChild(input);
                                }
                                this.copied = true;
                                setTimeout(() => { this.copied = false; }, 1600);
                            }
                        }"
                    >
                        <div class="flex items-stretch overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                            @empty($manualSetupKey)
                                <div class="flex w-full items-center justify-center p-3 text-slate-400">
                                    <flux:icon.loading variant="mini" />
                                </div>
                            @else
                                <input
                                    type="text"
                                    readonly
                                    value="{{ $manualSetupKey }}"
                                    aria-label="Kunci setup manual 2FA"
                                    class="min-w-0 flex-1 bg-transparent px-3 py-2.5 font-mono text-xs tracking-wider text-slate-800 outline-none dark:text-slate-100"
                                />

                                <button
                                    type="button"
                                    @click="copy(@js($manualSetupKey))"
                                    aria-label="Salin kunci setup"
                                    class="flex cursor-pointer items-center gap-1 border-l border-slate-200 bg-white px-3 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                                >
                                    <flux:icon.document-duplicate x-show="!copied" variant="outline" class="size-4" />
                                    <flux:icon.check x-show="copied" x-cloak variant="solid" class="size-4 text-emerald-500" />
                                </button>
                            @endempty
                        </div>
                    </div>
                </div>

                <flux:button
                    :disabled="$errors->has('setupData') || blank($manualSetupKey)"
                    variant="primary"
                    size="sm"
                    class="w-full cursor-pointer bg-brand-700! text-white! hover:bg-brand-800! dark:bg-brand-400! dark:text-brand-950! dark:hover:bg-brand-300!"
                    wire:click="showVerificationIfNecessary"
                >
                    {{ $this->modalConfig['buttonText'] }}
                </flux:button>
            @endif
        </div>
    </flux:modal>
</div>