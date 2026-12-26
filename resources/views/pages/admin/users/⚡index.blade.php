<?php

use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

new #[Title('Manajemen Pengguna')]
    class extends Component {
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = ''; // '' | 'active' | 'inactive'

    // Properti modal Create / Edit
    public bool $showFormModal = false;

    public ?int $editingUserId = null;

    public string $full_name = '';

    public string $username = '';

    public string $email = '';

    public string $phone_number = '';

    public string $role = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'roleFilter', 'statusFilter']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetForm();
        $this->editingUserId = null;
        $this->is_active = true;
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetForm();
        $user = User::query()->with('roles:id,name')->findOrFail($id);

        $this->editingUserId = $user->id;
        $this->full_name = $user->full_name;
        $this->username = $user->username ?? '';
        $this->email = $user->email;
        $this->phone_number = $user->phone_number;
        $this->role = $user->roles->first()?->name ?? '';
        $this->is_active = (bool) $user->is_active;
        $this->showFormModal = true;
    }

    public function save(): void
    {
        $isEdit = $this->editingUserId !== null;

        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'username' => [
                'nullable',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($this->editingUserId),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingUserId),
            ],
            'phone_number' => ['required', 'string', 'max:30'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'is_active' => ['boolean'],
            'password' => $isEdit
                ? ['nullable', 'string', 'min:8', 'confirmed']
                : ['required', 'string', 'min:8', 'confirmed'],
        ];

        $messages = [
            'full_name.required' => 'Nama lengkap wajib diisi.',
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'username.unique' => 'Username sudah digunakan.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'phone_number.required' => 'Nomor telepon wajib diisi.',
            'role.required' => 'Role pengguna wajib dipilih.',
            'role.exists' => 'Role tidak valid.',
            'password.required' => 'Password wajib diisi untuk pengguna baru.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];

        $validated = $this->validate($rules, $messages);

        $payload = [
            'full_name' => trim($validated['full_name']),
            'username' => filled($validated['username']) ? trim($validated['username']) : null,
            'email' => strtolower(trim($validated['email'])),
            'phone_number' => trim($validated['phone_number']),
            'is_active' => $this->editingUserId === auth()->id() ? true : (bool) $this->is_active,
        ];

        if (filled($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        if ($isEdit) {
            $user = User::query()->findOrFail($this->editingUserId);
            $user->update($payload);
            $message = 'Data pengguna berhasil diperbarui.';
        } else {
            $payload['email_verified_at'] = now();
            $user = User::query()->create($payload);
            $message = 'Pengguna baru berhasil ditambahkan.';
        }

        $user->syncRoles([$validated['role']]);

        $this->showFormModal = false;
        $this->resetForm();

        Flux::toast(text: $message, variant: 'success');
        unset($this->users);
        unset($this->stats);
    }

    public function toggleActive(int $id): void
    {
        if ($id === auth()->id()) {
            Flux::toast(text: 'Anda tidak dapat menonaktifkan akun sendiri.', variant: 'warning');
            return;
        }

        $user = User::query()->findOrFail($id);
        $user->update(['is_active' => ! $user->is_active]);

        Flux::toast(
            text: $user->is_active ? 'Akun pengguna diaktifkan.' : 'Akun pengguna dinonaktifkan.',
            variant: 'success'
        );
        unset($this->users);
        unset($this->stats);
    }

    public function delete(int $id): void
    {
        if ($id === auth()->id()) {
            Flux::toast(text: 'Anda tidak dapat menghapus akun sendiri.', variant: 'warning');
            return;
        }

        $user = User::query()->findOrFail($id);
        $user->delete();

        Flux::toast(text: 'Pengguna berhasil dihapus.', variant: 'success');
        unset($this->users);
        unset($this->stats);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset([
            'editingUserId',
            'full_name',
            'username',
            'email',
            'phone_number',
            'role',
            'password',
            'password_confirmation',
        ]);
        $this->is_active = true;
    }

    #[Computed]
    public function roles(): Collection
    {
        return Role::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function stats(): array
    {
        $base = User::query();

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->count(),
            'inactive' => (clone $base)->where('is_active', false)->count(),
        ];
    }

    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->with('roles:id,name')
            ->when($this->search !== '', function ($query): void {
                $keyword = '%' . trim($this->search) . '%';
                $query->where(function ($sub) use ($keyword): void {
                    $sub->where('full_name', 'like', $keyword)
                        ->orWhere('username', 'like', $keyword)
                        ->orWhere('email', 'like', $keyword)
                        ->orWhere('phone_number', 'like', $keyword);
                });
            })
            ->when($this->roleFilter !== '', function ($query): void {
                $query->whereHas('roles', fn ($q) => $q->where('name', $this->roleFilter));
            })
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->latest()
            ->paginate(10);
    }
};
?>

<div class="space-y-5">
    {{-- HEADER --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-indigo-400/15 blur-2xl dark:bg-indigo-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-sky-600 text-white shadow-md shadow-indigo-500/20">
                    <flux:icon.users class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] text-indigo-600 dark:text-indigo-400">
                            Pengaturan Sistem
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-indigo-500"></span>
                            {{ $this->stats['total'] }} akun
                        </span>
                    </div>

                    <h2 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Manajemen Pengguna
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola akun petugas, penetapan role (admin, kamtib, dok, bk), dan status aktif pengguna.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 text-center dark:border-slate-700 dark:bg-slate-800/40">
                    <div class="text-sm font-bold text-slate-700 dark:text-slate-200">{{ $this->stats['total'] }}</div>
                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Total</div>
                </div>
                <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-3 py-2 text-center dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300">{{ $this->stats['active'] }}</div>
                    <div class="text-[10px] font-medium text-emerald-600/80 dark:text-emerald-400/80">Aktif</div>
                </div>
                <div class="rounded-xl border border-rose-200/70 bg-rose-50/70 px-3 py-2 text-center dark:border-rose-900/50 dark:bg-rose-950/30">
                    <div class="text-sm font-bold text-rose-700 dark:text-rose-300">{{ $this->stats['inactive'] }}</div>
                    <div class="text-[10px] font-medium text-rose-600/80 dark:text-rose-400/80">Nonaktif</div>
                </div>
            </div>
        </div>
    </header>

    {{-- TOOLBAR --}}
    <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
        <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
            <div class="w-full sm:w-64">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    placeholder="Cari nama, username, email, HP..." size="sm" />
            </div>

            <div class="w-full sm:w-44">
                <flux:select wire:model.live="roleFilter" size="sm">
                    <flux:select.option value="">Semua Role</flux:select.option>
                    @foreach ($this->roles as $roleItem)
                        <flux:select.option value="{{ $roleItem->name }}">{{ strtoupper($roleItem->name) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-full sm:w-40">
                <flux:select wire:model.live="statusFilter" size="sm">
                    <flux:select.option value="">Semua Status</flux:select.option>
                    <flux:select.option value="active">Aktif</flux:select.option>
                    <flux:select.option value="inactive">Nonaktif</flux:select.option>
                </flux:select>
            </div>

            @if ($search !== '' || $roleFilter !== '' || $statusFilter !== '')
                <flux:button variant="ghost" size="xs" icon="x-mark" wire:click="resetFilters">
                    Reset
                </flux:button>
            @endif
        </div>

        <div class="shrink-0">
            <flux:button variant="primary" size="sm" icon="plus"
                wire:click="openCreateModal"
                class="w-full sm:w-auto !bg-indigo-600 hover:!bg-indigo-700 dark:!bg-indigo-500 dark:hover:!bg-indigo-400 shadow-sm shadow-indigo-500/20">
                Tambah Pengguna
            </flux:button>
        </div>
    </div>

    {{-- TABLE --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                    <tr>
                        <th class="w-12 px-4 py-3 font-semibold text-center">No</th>
                        <th class="px-4 py-3 font-semibold">Pengguna</th>
                        <th class="px-4 py-3 font-semibold">Kontak</th>
                        <th class="px-4 py-3 font-semibold">Role</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->users as $user)
                        @php
                            $roleName = $user->roles->first()?->name;
                            $roleColor = match ($roleName) {
                                'admin' => 'indigo',
                                'kamtib' => 'rose',
                                'dok' => 'emerald',
                                'bk' => 'sky',
                                default => 'zinc',
                            };
                            $isSelf = $user->id === auth()->id();
                        @endphp
                        <tr wire:key="user-{{ $user->id }}"
                            class="group hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors">

                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->users->firstItem() ?? 1) + $loop->index }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                        {{ $user->initials() }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 dark:text-white flex items-center gap-1.5">
                                            <span class="truncate">{{ $user->full_name }}</span>
                                            @if ($isSelf)
                                                <flux:badge size="sm" color="zinc">Anda</flux:badge>
                                            @endif
                                        </div>
                                        <div class="mt-0.5 font-mono text-[10px] text-slate-500 dark:text-slate-400">
                                            {{ $user->username ? '@' . $user->username : '—' }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-800 dark:text-slate-200">{{ $user->email }}</div>
                                <div class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400 font-mono">{{ $user->phone_number }}</div>
                            </td>

                            <td class="px-4 py-3">
                                @if ($roleName)
                                    <flux:badge size="sm" :color="$roleColor">
                                        {{ strtoupper($roleName) }}
                                    </flux:badge>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                @if ($user->is_active)
                                    <flux:badge size="sm" color="emerald">Aktif</flux:badge>
                                @else
                                    <flux:badge size="sm" color="rose">Nonaktif</flux:badge>
                                @endif
                            </td>

                            <td class="px-3 py-2 text-right">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal"
                                        class="!p-1 rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-300" />

                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="openEditModal({{ $user->id }})">
                                            Ubah
                                        </flux:menu.item>

                                        @if (! $isSelf)
                                            <flux:menu.item :icon="$user->is_active ? 'no-symbol' : 'check-circle'"
                                                wire:click="toggleActive({{ $user->id }})">
                                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </flux:menu.item>

                                            <flux:menu.separator />

                                            <flux:menu.item variant="danger" icon="trash"
                                                wire:click="delete({{ $user->id }})"
                                                wire:confirm="Hapus akun '{{ $user->full_name }}'?">
                                                Hapus
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data pengguna.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->users->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->users->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Create / Edit --}}
    <flux:modal wire:model="showFormModal" class="w-full max-w-lg !p-0 overflow-hidden rounded-3xl">
        <div class="bg-gradient-to-r from-indigo-600 to-sky-500 px-4 py-2.5">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <flux:icon.user-plus class="size-3.5 text-white" />
                </div>
                <div>
                    <h3 class="text-[12.5px] font-semibold text-white leading-tight">
                        {{ $editingUserId ? 'Ubah Pengguna' : 'Tambah Pengguna Baru' }}
                    </h3>
                    <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                        Lengkapi identitas akun, role akses, dan status aktif
                    </p>
                </div>
            </div>
        </div>

        <form wire:submit="save">
            <div class="px-4 sm:px-5 py-4 space-y-3 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input wire:model="full_name" label="Nama Lengkap" placeholder="Contoh: Ahmad Fauzi" required size="sm" />
                    <flux:input wire:model="username" label="Username (opsional)" placeholder="Contoh: ahmad" size="sm" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input type="email" wire:model="email" label="Email" placeholder="nama@perizinan.test" required size="sm" />
                    <flux:input wire:model="phone_number" label="Nomor Telepon" placeholder="0812xxxxxxxx" required size="sm" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                    <flux:select wire:model="role" label="Role Akses" required size="sm">
                        <flux:select.option value="">Pilih role...</flux:select.option>
                        @foreach ($this->roles as $roleItem)
                            <flux:select.option value="{{ $roleItem->name }}">{{ strtoupper($roleItem->name) }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="pb-1.5">
                        <flux:switch wire:model="is_active" label="Akun Aktif"
                            :disabled="$editingUserId === auth()->id()" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 border-t border-slate-100 dark:border-zinc-800">
                    <flux:input type="password" wire:model="password"
                        :label="$editingUserId ? 'Password Baru (opsional)' : 'Password'"
                        :placeholder="$editingUserId ? 'Kosongkan jika tidak diubah' : 'Minimal 8 karakter'"
                        :required="! $editingUserId"
                        size="sm"
                        viewable />
                    <flux:input type="password" wire:model="password_confirmation"
                        label="Konfirmasi Password"
                        placeholder="Ulangi password"
                        :required="! $editingUserId"
                        size="sm"
                        viewable />
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                <button type="button" wire:click="$set('showFormModal', false)"
                    class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 transition">
                    <flux:icon.check class="size-3.5" />
                    <span wire:loading.remove wire:target="save">{{ $editingUserId ? 'Simpan Perubahan' : 'Tambah Pengguna' }}</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    </flux:modal>
</div>