<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    public function deleteUser(Logout $logout): void
    {
        $this->validate(
            ['password' => $this->currentPasswordRules()],
            [
                'password.required' => 'Masukkan kata sandi Anda untuk konfirmasi.',
                'password.current_password' => 'Kata sandi yang Anda masukkan tidak sesuai.',
            ],
        );

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div>
    <flux:modal
        name="confirm-user-deletion"
        :show="$errors->isNotEmpty()"
        focusable
        class="w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-white p-0! dark:border-slate-700 dark:bg-slate-900">
        <form method="POST" wire:submit="deleteUser">
            {{-- Header Gradien --}}
            <div class="bg-gradient-to-r from-rose-600 to-red-600 px-5 py-4 text-white">
                <div class="flex items-center gap-3">
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/20 ring-1 ring-white/25">
                        <flux:icon.exclamation-triangle class="size-4 text-white" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold leading-tight">Konfirmasi Hapus Akun</h3>
                        <p class="mt-0.5 text-[11px] text-white/85">Tindakan ini permanen dan tidak dapat dibatalkan.</p>
                    </div>
                </div>
            </div>

            {{-- Body --}}
            <div class="space-y-4 p-5 text-xs">
                <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-3 leading-5 text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200">
                    Apakah Anda yakin ingin menghapus akun ini secara permanen? Masukkan kata sandi Anda saat ini untuk melanjutkan proses penghapusan.
                </div>

                <flux:input
                    wire:model="password"
                    :label="__('Kata Sandi')"
                    type="password"
                    size="sm"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi Anda"
                    viewable />
            </div>

            {{-- Footer --}}
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50/70 px-5 py-3 dark:border-slate-800 dark:bg-slate-950/40">
                <flux:modal.close>
                    <button type="button"
                        class="cursor-pointer rounded-full border border-slate-300 bg-white px-4 py-1.5 text-[11.5px] font-medium text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                        Batal
                    </button>
                </flux:modal.close>

                <flux:button
                    variant="danger"
                    type="submit"
                    size="sm"
                    data-test="confirm-delete-user-button"
                    wire:loading.attr="disabled"
                    wire:target="deleteUser"
                    class="cursor-pointer rounded-full!">
                    <span wire:loading.remove wire:target="deleteUser">Hapus Permanen</span>
                    <span wire:loading wire:target="deleteUser">Menghapus…</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>