<?php

use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Pengaturan Akun')] class extends Component {
    use ProfileValidationRules, WithFileUploads;

    public string $full_name = '';

    public string $username = '';

    public string $email = '';

    public string $phone_number = '';

    public $avatar = null;

    public ?string $currentAvatar = null;

    public bool $removeAvatar = false;

    public function mount(): void
    {
        $this->fillFromUser();
    }

    public function updatedAvatar(): void
    {
        $this->validateOnly('avatar', [
            'avatar' => $this->avatarRules(),
        ], $this->profileMessages());

        $this->removeAvatar = false;
    }

    public function markRemoveAvatar(): void
    {
        $this->avatar = null;
        $this->removeAvatar = true;
        $this->resetErrorBag('avatar');
    }

    public function cancelAvatarSelection(): void
    {
        $this->avatar = null;
        $this->removeAvatar = false;
        $this->resetErrorBag('avatar');
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->avatar = null;
        $this->removeAvatar = false;
        $this->fillFromUser();
    }

    #[On('two-factor-enabled')]
    #[On('two-factor-disabled')]
    public function refreshSecurityBadge(): void
    {
        unset($this->twoFactorActive);
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $this->full_name = trim($this->full_name);
        $this->username = trim($this->username);
        $this->email = trim($this->email);
        $this->phone_number = trim($this->phone_number);

        $validated = $this->validate(
            array_merge($this->profileRules($user->id), [
                'avatar' => $this->avatarRules(),
            ]),
            $this->profileMessages(),
        );

        unset($validated['avatar']);
        $validated['phone_number'] = $validated['phone_number'] !== '' ? $validated['phone_number'] : null;

        if ($this->avatar) {
            $newPath = $this->avatar->store('avatars', 'public');
            $this->deleteStoredAvatar($user->avatar);
            $validated['avatar'] = $newPath;
        } elseif ($this->removeAvatar) {
            $this->deleteStoredAvatar($user->avatar);
            $validated['avatar'] = null;
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->avatar = null;
        $this->removeAvatar = false;
        $this->currentAvatar = $user->avatar;

        unset($this->avatarUrl, $this->initials, $this->isEmailVerified);

        Flux::toast(variant: 'success', text: 'Profil berhasil diperbarui.');
        $this->dispatch('profile-updated', name: $user->full_name);
    }

    #[Computed]
    public function avatarUrl(): ?string
    {
        if ($this->removeAvatar || ! $this->currentAvatar) {
            return null;
        }

        if ($this->isExternalUrl($this->currentAvatar)) {
            return $this->currentAvatar;
        }

        $normalized = $this->normalizeAvatarPath($this->currentAvatar);

        return $normalized && Storage::disk('public')->exists($normalized)
            ? Storage::disk('public')->url($normalized)
            : null;
    }

    #[Computed]
    public function initials(): string
    {
        $source = $this->full_name !== '' ? $this->full_name : ($this->username !== '' ? $this->username : $this->email);

        $initials = collect(explode(' ', trim($source)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : '?';
    }

    #[Computed]
    public function roles(): array
    {
        return Auth::user()?->getRoleNames()->values()->all() ?? [];
    }

    #[Computed]
    public function isActive(): bool
    {
        return (bool) (Auth::user()?->is_active ?? false);
    }

    #[Computed]
    public function twoFactorActive(): bool
    {
        $user = Auth::user();

        return $user !== null
            && method_exists($user, 'hasEnabledTwoFactorAuthentication')
            && $user->hasEnabledTwoFactorAuthentication();
    }

    #[Computed]
    public function isEmailVerified(): bool
    {
        return Auth::user()?->email_verified_at !== null;
    }

    #[Computed]
    public function joinedAt(): ?string
    {
        $createdAt = Auth::user()?->created_at;

        return $createdAt ? $createdAt->locale('id')->translatedFormat('d M Y') : null;
    }

    private function fillFromUser(): void
    {
        $user = Auth::user();

        $this->full_name = (string) ($user->full_name ?? $user->name ?? '');
        $this->username = (string) ($user->username ?? '');
        $this->email = (string) ($user->email ?? '');
        $this->phone_number = (string) ($user->phone_number ?? '');
        $this->currentAvatar = $user->avatar;
    }

    private function deleteStoredAvatar(?string $path): void
    {
        if (! $path || $this->isExternalUrl($path)) {
            return;
        }

        $normalized = $this->normalizeAvatarPath($path);

        if ($normalized && Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }

    private function normalizeAvatarPath(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $trimmed = ltrim($path, '/');

        return str_starts_with($trimmed, 'storage/')
            ? substr($trimmed, strlen('storage/'))
            : $trimmed;
    }

    private function isExternalUrl(string $path): bool
    {
        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://');
    }
};
?>

@php
    $previewUrl = null;
    $stagedFileName = null;
    $stagedFileSize = null;

    if ($avatar && ! $errors->has('avatar')) {
        if (method_exists($avatar, 'isPreviewable') && $avatar->isPreviewable()) {
            $previewUrl = $avatar->temporaryUrl();
        }
        if (method_exists($avatar, 'getClientOriginalName')) {
            $stagedFileName = $avatar->getClientOriginalName();
        }
        $bytes = method_exists($avatar, 'getSize') ? $avatar->getSize() : null;
        if (is_numeric($bytes) && $bytes > 0) {
            $stagedFileSize = $bytes >= 1048576
                ? number_format($bytes / 1048576, 2) . ' MB'
                : number_format($bytes / 1024, 0) . ' KB';
        }
    }

    $displayAvatar = $previewUrl ?? $this->avatarUrl;
@endphp

<section class="w-full">
    <x-pages::settings.layout>
        {{-- Grid 2 Kolom Sama Tinggi --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-stretch">
            {{-- ═══════════ KOLOM KIRI: PROFILE (full height) + HAPUS AKUN ═══════════ --}}
            <div class="flex min-w-0 flex-col gap-5 lg:col-span-6">
                <form wire:submit="updateProfileInformation"
                    class="flex flex-1 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    {{-- Satu file input terpusat (dipicu tombol kamera & tombol unggah) --}}
                    <input id="profile-avatar-input" type="file" wire:model="avatar"
                        accept="image/png,image/jpeg,image/webp" class="sr-only" />

                    {{-- Cover Banner Gradien --}}
                    <div class="relative h-24 shrink-0 overflow-hidden bg-gradient-to-r from-brand-700 via-brand-600 to-teal-600 sm:h-28">
                        <div aria-hidden="true" class="bg-texture-grid-static pointer-events-none absolute inset-0 opacity-40"></div>
                        <div aria-hidden="true" class="pointer-events-none absolute -right-10 -top-10 size-40 rounded-full bg-teal-300/30 blur-2xl"></div>
                        <div aria-hidden="true" class="pointer-events-none absolute -bottom-12 left-10 size-36 rounded-full bg-sky-300/20 blur-2xl"></div>

                        {{-- Pill Status Akun & 2FA di Pojok Kanan Atas Banner --}}
                        <div class="relative z-10 flex flex-wrap items-center justify-end gap-1.5 p-3.5">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[10px] font-semibold text-white ring-1 ring-white/25 backdrop-blur-md">
                                <span class="relative flex size-1.5">
                                    @if ($this->isActive)
                                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-300 opacity-75"></span>
                                    @endif
                                    <span class="relative inline-flex size-1.5 rounded-full {{ $this->isActive ? 'bg-emerald-400' : 'bg-slate-300' }}"></span>
                                </span>
                                {{ $this->isActive ? 'Akun Aktif' : 'Nonaktif' }}
                            </span>

                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-semibold ring-1 backdrop-blur-md {{ $this->twoFactorActive ? 'bg-emerald-400/25 text-emerald-50 ring-emerald-200/40' : 'bg-white/10 text-white/80 ring-white/20' }}">
                                <flux:icon.shield-check class="size-3" />
                                {{ $this->twoFactorActive ? '2FA Aktif' : '2FA Nonaktif' }}
                            </span>
                        </div>
                    </div>

                    {{-- Area Avatar Overlapping & Identitas Ringkas --}}
                    <div class="shrink-0 px-4 pb-4 sm:px-5">
                        <div class="-mt-11 flex flex-col gap-3 sm:-mt-12 sm:flex-row sm:items-end sm:justify-between">
                            {{-- Avatar + Floating Camera Trigger --}}
                            <div class="relative size-22 shrink-0 sm:size-24">
                                <div class="size-full overflow-hidden rounded-full bg-gradient-to-br from-brand-100 via-white to-teal-100 shadow-lg ring-4 {{ $removeAvatar ? 'ring-amber-300 dark:ring-amber-500/70' : 'ring-white dark:ring-slate-900' }} dark:from-brand-900 dark:via-slate-800 dark:to-teal-900">
                                    @if ($displayAvatar)
                                        <img src="{{ $displayAvatar }}" alt="Foto profil {{ $full_name }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full items-center justify-center font-display text-2xl font-extrabold tracking-tight text-brand-700 dark:text-brand-200">
                                            {{ $this->initials }}
                                        </div>
                                    @endif

                                    {{-- Overlay Loading Upload --}}
                                    <div wire:loading.flex wire:target="avatar"
                                        class="absolute inset-0 items-center justify-center rounded-full bg-slate-950/60 text-white backdrop-blur-[1px]">
                                        <svg class="size-6 animate-spin" viewBox="0 0 24 24" fill="none">
                                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".3" />
                                            <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                                        </svg>
                                    </div>
                                </div>

                                {{-- Tombol Kamera Melayang --}}
                                <label for="profile-avatar-input" title="Ganti foto profil"
                                    class="absolute bottom-0 right-0 flex size-8 cursor-pointer items-center justify-center rounded-full border-2 border-white bg-brand-700 text-white shadow-md transition hover:scale-105 hover:bg-brand-800 active:scale-95 dark:border-slate-900 dark:bg-brand-400 dark:text-brand-950 dark:hover:bg-brand-300">
                                    <flux:icon.camera class="size-3.5" />
                                </label>
                            </div>

                            {{-- Aksi Foto --}}
                            <div class="flex flex-wrap items-center gap-1.5 sm:pb-1">
                                <label for="profile-avatar-input"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                                    <flux:icon.photo class="size-3.5" />
                                    <span>{{ $displayAvatar ? 'Ganti Foto' : 'Unggah Foto' }}</span>
                                </label>

                                @if ($avatar || $removeAvatar)
                                    <button type="button" wire:click="cancelAvatarSelection"
                                        class="cursor-pointer rounded-full px-3 py-1.5 text-[11px] font-medium text-slate-600 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                                        Batal
                                    </button>
                                @elseif ($this->avatarUrl)
                                    <button type="button" wire:click="markRemoveAvatar"
                                        class="cursor-pointer rounded-full border border-rose-200 bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300 dark:hover:bg-rose-950/60">
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </div>

                        {{-- Nama, Handle & Role --}}
                        <div class="mt-3 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-display text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {{ $full_name !== '' ? $full_name : 'Pengguna' }}
                                </h3>
                                @if ($this->isEmailVerified)
                                    <span title="Email terverifikasi" class="inline-flex items-center text-sky-500">
                                        <flux:icon.check-badge variant="solid" class="size-4" />
                                    </span>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($username !== '')
                                    <span class="font-mono text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                                        {{ '@' . $username }}
                                    </span>
                                @endif

                                @foreach ($this->roles as $roleName)
                                    @php
                                        $roleColor = match (strtolower(trim($roleName))) {
                                            'dok' => 'emerald',
                                            'kamtib' => 'amber',
                                            'bk' => 'indigo',
                                            'admin', 'super admin', 'super-admin' => 'sky',
                                            default => 'zinc',
                                        };
                                    @endphp
                                    <flux:badge wire:key="profile-role-{{ $loop->index }}" size="sm" :color="$roleColor">
                                        {{ strtoupper($roleName) }}
                                    </flux:badge>
                                @endforeach
                            </div>

                            {{-- Chip Info Cepat Akun --}}
                            <div class="grid grid-cols-1 gap-2 pt-1.5 sm:grid-cols-2">
                                <div class="flex min-w-0 items-center gap-2 rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-800/40">
                                    <flux:icon.envelope class="size-3.5 shrink-0 text-slate-400" />
                                    <span class="truncate text-[11px] font-medium text-slate-700 dark:text-slate-200">
                                        {{ $email !== '' ? $email : 'Belum diisi' }}
                                    </span>
                                </div>

                                <div class="flex min-w-0 items-center gap-2 rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-800/40">
                                    <flux:icon.phone class="size-3.5 shrink-0 text-slate-400" />
                                    <span class="truncate text-[11px] font-medium {{ $phone_number !== '' ? 'tabular-nums text-slate-700 dark:text-slate-200' : 'text-slate-400 italic' }}">
                                        {{ $phone_number !== '' ? $phone_number : 'No. HP belum diisi' }}
                                    </span>
                                </div>

                                @if ($this->joinedAt)
                                    <div class="flex min-w-0 items-center gap-2 rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 sm:col-span-2 dark:border-slate-800 dark:bg-slate-800/40">
                                        <flux:icon.calendar-days class="size-3.5 shrink-0 text-slate-400" />
                                        <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                            Bergabung sejak <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ $this->joinedAt }}</strong>
                                        </span>
                                    </div>
                                @endif
                            </div>

                            {{-- Status Foto / File Terpilih --}}
                            @if ($removeAvatar)
                                <div class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50/80 px-3 py-2 text-[11px] text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                    <flux:icon.exclamation-circle class="size-3.5 shrink-0" />
                                    <span>Foto profil akan dihapus saat Anda menekan <strong>Simpan Perubahan</strong>.</span>
                                </div>
                            @elseif ($previewUrl)
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/80 px-3 py-2 text-[11px] text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <flux:icon.check-circle class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                        <span class="truncate">
                                            <strong>{{ $stagedFileName ?? 'Foto baru' }}</strong> siap diterapkan
                                        </span>
                                    </div>
                                    @if ($stagedFileSize)
                                        <span class="shrink-0 font-mono text-[10px] opacity-80">{{ $stagedFileSize }}</span>
                                    @endif
                                </div>
                            @else
                                <p class="text-[10.5px] text-slate-400 dark:text-slate-500">
                                    Format JPG, JPEG, PNG, atau WEBP · Maksimal 2 MB.
                                </p>
                            @endif

                            @error('avatar')
                                <p class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Form Informasi Pribadi & Kontak (mengisi sisa tinggi kartu) --}}
                    <div class="flex flex-1 flex-col gap-4 border-t border-slate-100 p-4 sm:p-5 dark:border-slate-800">
                        <header class="flex items-center gap-2">
                            <flux:icon.identification class="size-4 text-teal-600 dark:text-teal-400" />
                            <h4 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Informasi Pribadi &amp; Kontak
                            </h4>
                            <div class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
                        </header>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <flux:input
                                wire:model="full_name"
                                :label="__('Nama Lengkap')"
                                type="text"
                                size="sm"
                                required
                                autocomplete="name"
                                placeholder="Masukkan nama lengkap" />

                            <flux:input
                                wire:model="username"
                                :label="__('Username')"
                                type="text"
                                size="sm"
                                required
                                autocomplete="username"
                                placeholder="contoh: kamtib.ahmad" />

                            <flux:input
                                wire:model="email"
                                :label="__('Alamat Email')"
                                type="email"
                                size="sm"
                                required
                                autocomplete="email"
                                placeholder="nama@domain.com" />

                            <flux:input
                                wire:model="phone_number"
                                :label="__('Nomor Telepon / WhatsApp')"
                                type="tel"
                                size="sm"
                                autocomplete="tel"
                                placeholder="08xxxxxxxxxx (opsional)" />
                        </div>

                        <div class="mt-auto flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-end dark:border-slate-800">
                            <flux:button
                                type="button"
                                variant="outline"
                                size="sm"
                                wire:click="resetForm"
                                wire:loading.attr="disabled"
                                class="w-full cursor-pointer sm:w-auto">
                                Reset
                            </flux:button>

                            <flux:button
                                variant="primary"
                                type="submit"
                                size="sm"
                                data-test="update-profile-button"
                                wire:loading.attr="disabled"
                                wire:target="updateProfileInformation,avatar"
                                class="w-full cursor-pointer bg-brand-700! text-white! hover:bg-brand-800! dark:bg-brand-400! dark:text-brand-950! dark:hover:bg-brand-300! sm:w-auto">
                                <span wire:loading.remove wire:target="updateProfileInformation">Simpan Perubahan</span>
                                <span wire:loading wire:target="updateProfileInformation">Menyimpan…</span>
                            </flux:button>
                        </div>
                    </div>
                </form>

                {{-- Hapus Akun (anchored di dasar kolom kiri) --}}
                <div class="shrink-0">
                    <livewire:pages::settings.delete-user-form wire:key="settings-delete-user-form" />
                </div>
            </div>

            {{-- ═══════════ KOLOM KANAN: SECURITY + APPEARANCE ═══════════ --}}
            <div class="flex min-w-0 flex-col gap-5 lg:col-span-6">
                <div class="flex flex-1 flex-col">
                    <livewire:pages::settings.security :embedded="true" wire:key="settings-security-panel" />
                </div>

                <div class="shrink-0">
                    <livewire:pages::settings.appearance :embedded="true" wire:key="settings-appearance-panel" />
                </div>
            </div>
        </div>
    </x-pages::settings.layout>
</section>