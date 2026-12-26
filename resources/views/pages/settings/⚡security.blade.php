<?php

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pengaturan Keamanan')] class extends Component {
    use PasswordValidationRules;

    public bool $embedded = false;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    public function updatePassword(): void
    {
        try {
            $validated = $this->validate(
                [
                    'current_password' => $this->currentPasswordRules(),
                    'password' => $this->passwordRules(),
                ],
                [
                    'current_password.required' => 'Kata sandi saat ini wajib diisi.',
                    'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
                    'password.required' => 'Kata sandi baru wajib diisi.',
                    'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
                ],
            );
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: 'Kata sandi berhasil diperbarui.');
    }

    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();

        Flux::toast(variant: 'success', text: 'Passkey berhasil dihapus.');
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;

        Flux::toast(variant: 'success', text: 'Autentikasi dua faktor berhasil diaktifkan.');
    }

    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;

        $this->dispatch('two-factor-disabled');

        Flux::toast(variant: 'success', text: 'Autentikasi dua faktor berhasil dinonaktifkan.');
    }
}; ?>

<div class="flex w-full flex-1 flex-col">
    @if (! $embedded)
        <x-pages::settings.layout>
    @endif

    <div class="flex flex-1 flex-col gap-5">
        {{-- 1. KARTU UBAH KATA SANDI --}}
        <form method="POST" wire:submit="updatePassword"
            class="{{ (! $canManageTwoFactor && ! $canManagePasskeys) ? 'flex-1' : 'shrink-0' }} flex flex-col gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900">
            <header class="flex items-center gap-2">
                <flux:icon.lock-closed class="size-4 text-teal-600 dark:text-teal-400" />
                <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Ubah Kata Sandi
                </h3>
                <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
            </header>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <flux:input
                        wire:model="current_password"
                        :label="__('Kata Sandi Saat Ini')"
                        type="password"
                        size="sm"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi saat ini"
                        viewable />
                </div>

                <flux:input
                    wire:model="password"
                    :label="__('Kata Sandi Baru')"
                    type="password"
                    size="sm"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    placeholder="Buat kata sandi baru"
                    viewable />

                <flux:input
                    wire:model="password_confirmation"
                    :label="__('Konfirmasi Kata Sandi Baru')"
                    type="password"
                    size="sm"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    placeholder="Ulangi kata sandi baru"
                    viewable />
            </div>

            <div class="mt-auto flex justify-end border-t border-slate-100 pt-4 dark:border-slate-800">
                <flux:button
                    variant="primary"
                    type="submit"
                    size="sm"
                    data-test="update-password-button"
                    wire:loading.attr="disabled"
                    wire:target="updatePassword"
                    class="w-full cursor-pointer bg-brand-700! text-white! hover:bg-brand-800! dark:bg-brand-400! dark:text-brand-950! dark:hover:bg-brand-300! sm:w-auto">
                    <span wire:loading.remove wire:target="updatePassword">Perbarui Kata Sandi</span>
                    <span wire:loading wire:target="updatePassword">Menyimpan…</span>
                </flux:button>
            </div>
        </form>

        {{-- 2. KARTU AUTENTIKASI DUA FAKTOR (2FA) --}}
        @if ($canManageTwoFactor)
            <section class="{{ ! $canManagePasskeys ? 'flex-1' : 'shrink-0' }} flex flex-col gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900" wire:cloak>
                <header class="flex items-center gap-2">
                    <flux:icon.shield-check class="size-4 text-emerald-600 dark:text-emerald-400" />
                    <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Autentikasi Dua Faktor (2FA)
                    </h3>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
                    @if ($twoFactorEnabled)
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                            <span class="relative flex size-1.5">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-500 opacity-75"></span>
                                <span class="relative inline-flex size-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400"></span>
                            </span>
                            Aktif
                        </span>
                    @else
                        <flux:badge size="sm" color="zinc">Nonaktif</flux:badge>
                    @endif
                </header>

                @if ($twoFactorEnabled)
                    <div class="space-y-4">
                        <p class="text-xs leading-5 text-slate-600 dark:text-slate-300">
                            Saat masuk, Anda akan diminta memasukkan kode OTP 6 digit dari aplikasi autentikator di perangkat Anda.
                        </p>

                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <flux:button
                                variant="danger"
                                size="sm"
                                icon="shield-exclamation"
                                wire:click="disable"
                                wire:confirm="Nonaktifkan autentikasi dua faktor untuk akun Anda? Keamanan login akan berkurang."
                                wire:loading.attr="disabled"
                                wire:target="disable"
                                class="cursor-pointer">
                                Nonaktifkan 2FA
                            </flux:button>
                        </div>

                        <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation wire:key="settings-2fa-recovery-codes" />
                    </div>
                @else
                    <div class="mt-auto flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">
                            Tambahkan lapisan keamanan ekstra menggunakan kode OTP dari aplikasi autentikator.
                        </p>

                        <flux:modal.trigger name="two-factor-setup-modal">
                            <flux:button
                                variant="primary"
                                size="sm"
                                icon="qr-code"
                                wire:click="$dispatch('start-two-factor-setup')"
                                class="w-full shrink-0 cursor-pointer bg-emerald-600! text-white! hover:bg-emerald-700! dark:bg-emerald-500! dark:text-emerald-950! dark:hover:bg-emerald-400! sm:w-auto">
                                Aktifkan 2FA
                            </flux:button>
                        </flux:modal.trigger>
                    </div>

                    <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" wire:key="settings-2fa-setup-modal" />
                @endif
            </section>
        @endif

        {{-- 3. KARTU PASSKEYS --}}
        @if ($canManagePasskeys)
            <section class="flex flex-1 flex-col gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900" wire:cloak>
                <header class="flex items-center gap-2">
                    <flux:icon.finger-print class="size-4 text-sky-600 dark:text-sky-400" />
                    <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Passkeys
                    </h3>
                    <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
                    <flux:badge size="sm" color="sky">{{ count($passkeys) }}</flux:badge>
                </header>

                <div class="overflow-hidden rounded-xl border border-slate-200/80 divide-y divide-slate-100 dark:border-slate-800 dark:divide-slate-800">
                    @forelse ($passkeys as $passkey)
                        <div wire:key="passkey-{{ $passkey['id'] }}"
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-sky-200/60 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900/60">
                                    <flux:icon.key class="size-4" />
                                </div>
                                <div class="min-w-0 space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $passkey['name'] }}</p>
                                        @if ($passkey['authenticator'])
                                            <flux:badge size="sm" color="zinc">{{ $passkey['authenticator'] }}</flux:badge>
                                        @endif
                                    </div>
                                    <p class="text-[10.5px] text-slate-500 dark:text-slate-400">
                                        Ditambahkan {{ $passkey['created_at_diff'] }}
                                        @if ($passkey['last_used_at_diff'])
                                            <span class="mx-1 text-slate-300 dark:text-slate-600">·</span>
                                            Terakhir digunakan {{ $passkey['last_used_at_diff'] }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <flux:button
                                variant="ghost"
                                size="sm"
                                icon="trash"
                                icon:variant="outline"
                                aria-label="Hapus passkey {{ $passkey['name'] }}"
                                wire:click="confirmDelete({{ $passkey['id'] }})"
                                class="shrink-0 cursor-pointer text-rose-500! hover:bg-rose-50! hover:text-rose-600! dark:hover:bg-rose-950/40!" />
                        </div>
                    @empty
                        <div class="px-4 py-6 text-center">
                            <div class="mx-auto mb-2.5 flex size-10 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500">
                                <flux:icon.key class="size-5" />
                            </div>
                            <p class="text-xs font-semibold text-slate-800 dark:text-slate-200">Belum ada passkey terdaftar</p>
                            <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                                Tambahkan passkey untuk masuk tanpa mengetik kata sandi.
                            </p>
                        </div>
                    @endforelse
                </div>

                <div class="mt-auto pt-0.5">
                    <x-passkey-registration />
                </div>
            </section>
        @endif
    </div>

    @if (! $embedded)
        </x-pages::settings.layout>
    @endif

    {{-- MODAL HAPUS PASSKEY --}}
    <flux:modal
        name="delete-passkey-modal"
        class="w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-white p-0! dark:border-slate-700 dark:bg-slate-900"
        @close="closeDeleteModal"
        wire:model="showDeleteModal">
        <div class="bg-gradient-to-r from-rose-600 to-red-600 px-5 py-4 text-white">
            <div class="flex items-center gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/20 ring-1 ring-white/25">
                    <flux:icon.trash class="size-4 text-white" />
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold leading-tight">Hapus Passkey</h3>
                    <p class="mt-0.5 text-[11px] text-white/85">Tindakan ini mencabut akses login cepat dari perangkat tersebut.</p>
                </div>
            </div>
        </div>

        <div class="p-5 text-xs leading-5 text-slate-600 dark:text-slate-300">
            Apakah Anda yakin ingin menghapus passkey <strong class="font-semibold text-slate-900 dark:text-white">{{ $deletingPasskeyName }}</strong>?
            Setelah dihapus, passkey ini tidak lagi dapat digunakan untuk masuk ke akun Anda.
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50/70 px-5 py-3 dark:border-slate-800 dark:bg-slate-950/40">
            <button type="button" wire:click="closeDeleteModal"
                class="cursor-pointer rounded-full border border-slate-300 bg-white px-4 py-1.5 text-[11.5px] font-medium text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                Batal
            </button>

            <flux:button
                variant="danger"
                size="sm"
                wire:click="deletePasskey"
                wire:loading.attr="disabled"
                wire:target="deletePasskey"
                class="cursor-pointer rounded-full!">
                <span wire:loading.remove wire:target="deletePasskey">Hapus Passkey</span>
                <span wire:loading wire:target="deletePasskey">Menghapus…</span>
            </flux:button>
        </div>
    </flux:modal>
</div>