<?php

use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

new #[Title('Peran & Akses')]
    class extends Component {
    use WithPagination;

    /** @var array<int, string> Role bawaan sistem yang tidak boleh diubah namanya / dihapus */
    private const PROTECTED_ROLES = ['admin', 'kamtib', 'dok', 'bk'];

    public string $search = '';

    // Properti modal Create / Edit Role & Hak Akses
    public bool $showFormModal = false;

    public ?int $editingRoleId = null;

    public string $name = '';

    /** @var array<int, string> */
    public array $selectedPermissions = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetForm();
        $this->editingRoleId = null;
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetForm();
        $role = Role::query()->with('permissions:id,name')->findOrFail($id);

        $this->editingRoleId = $role->id;
        $this->name = $role->name;
        $this->selectedPermissions = $role->permissions->pluck('name')->values()->all();
        $this->showFormModal = true;
    }

    public function isProtectedRole(string $roleName): bool
    {
        return in_array($roleName, self::PROTECTED_ROLES, true);
    }

    public function toggleAllPermissions(): void
    {
        $all = $this->allPermissionNames;

        $this->selectedPermissions = count($this->selectedPermissions) === count($all)
            ? []
            : $all;
    }

    public function toggleGroupPermissions(string $groupKey): void
    {
        $groupPermissions = collect($this->groupedPermissions[$groupKey]['items'] ?? [])
            ->pluck('name')
            ->all();

        $allSelected = empty(array_diff($groupPermissions, $this->selectedPermissions));

        if ($allSelected) {
            $this->selectedPermissions = array_values(array_diff($this->selectedPermissions, $groupPermissions));
        } else {
            $this->selectedPermissions = array_values(array_unique(array_merge($this->selectedPermissions, $groupPermissions)));
        }
    }

    public function save(): void
    {
        $isEdit = $this->editingRoleId !== null;
        $existingRole = $isEdit ? Role::query()->findOrFail($this->editingRoleId) : null;
        $isProtected = $existingRole ? $this->isProtectedRole($existingRole->name) : false;

        $guard = config('auth.defaults.guard', 'web');

        // Normalisasi nama role agar konsisten huruf kecil
        $normalizedName = $isProtected
            ? $existingRole->name
            : Str::slug(trim($this->name), '-');

        $this->name = $normalizedName;

        $rules = [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')
                    ->where('guard_name', $guard)
                    ->ignore($this->editingRoleId),
            ],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', $guard)],
        ];

        $messages = [
            'name.required' => 'Nama peran wajib diisi.',
            'name.unique' => 'Nama peran sudah terdaftar.',
            'selectedPermissions.*.exists' => 'Terdapat hak akses yang tidak valid.',
        ];

        $this->validate($rules, $messages);

        if ($existingRole) {
            if (! $isProtected) {
                $existingRole->update(['name' => $normalizedName]);
            }
            $role = $existingRole;
            $message = "Hak akses peran '{$role->name}' berhasil diperbarui.";
        } else {
            $role = Role::query()->create([
                'name' => $normalizedName,
                'guard_name' => $guard,
            ]);
            $message = "Peran baru '{$role->name}' berhasil ditambahkan.";
        }

        // Pastikan role admin selalu memiliki semua permission agar tidak terkunci keluar
        if ($role->name === 'admin') {
            $role->syncPermissions($this->allPermissionNames);
        } else {
            $role->syncPermissions($this->selectedPermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->showFormModal = false;
        $this->resetForm();

        Flux::toast(text: $message, variant: 'success');
        unset($this->roles);
        unset($this->stats);
    }

    public function delete(int $id): void
    {
        $role = Role::query()->withCount('users')->findOrFail($id);

        if ($this->isProtectedRole($role->name)) {
            Flux::toast(text: "Peran sistem '{$role->name}' tidak dapat dihapus.", variant: 'warning');
            return;
        }

        if ($role->users_count > 0) {
            Flux::toast(
                text: "Peran '{$role->name}' masih digunakan oleh {$role->users_count} pengguna.",
                variant: 'warning'
            );
            return;
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Flux::toast(text: "Peran '{$role->name}' berhasil dihapus.", variant: 'success');
        unset($this->roles);
        unset($this->stats);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingRoleId', 'name', 'selectedPermissions']);
    }

    #[Computed]
    public function allPermissionNames(): array
    {
        $guard = config('auth.defaults.guard', 'web');

        return Permission::query()
            ->where('guard_name', $guard)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Mengelompokkan permission berdasarkan prefix modul (sebelum tanda titik).
     *
     * @return array<string, array{label: string, items: array<int, array{name: string, action: string}>}>
     */
    #[Computed]
    public function groupedPermissions(): array
    {
        $groupLabels = [
            'permissions' => 'Perizinan Santri',
            'permission-extensions' => 'Perpanjangan Izin',
            'violations' => 'Pelanggaran Santri',
            'permission-letters' => 'Surat Izin',
        ];

        $actionLabels = [
            'view' => 'Lihat',
            'create' => 'Tambah / Buat',
            'update' => 'Ubah',
            'verify' => 'Verifikasi',
            'finish' => 'Selesaikan',
            'print' => 'Cetak / Export',
            'delete' => 'Hapus',
            'revoke' => 'Cabut Surat',
        ];

        $groups = [];

        foreach ($this->allPermissionNames as $permissionName) {
            [$prefix, $action] = array_pad(explode('.', $permissionName, 2), 2, $permissionName);

            if (! isset($groups[$prefix])) {
                $groups[$prefix] = [
                    'label' => $groupLabels[$prefix] ?? Str::headline($prefix),
                    'items' => [],
                ];
            }

            $groups[$prefix]['items'][] = [
                'name' => $permissionName,
                'action' => $actionLabels[$action] ?? Str::headline($action),
            ];
        }

        return $groups;
    }

    #[Computed]
    public function stats(): array
    {
        $guard = config('auth.defaults.guard', 'web');

        return [
            'roles' => Role::query()->where('guard_name', $guard)->count(),
            'permissions' => Permission::query()->where('guard_name', $guard)->count(),
            'custom_roles' => Role::query()
                ->where('guard_name', $guard)
                ->whereNotIn('name', self::PROTECTED_ROLES)
                ->count(),
        ];
    }

    #[Computed]
    public function roles(): LengthAwarePaginator
    {
        $guard = config('auth.defaults.guard', 'web');

        return Role::query()
            ->where('guard_name', $guard)
            ->withCount(['permissions', 'users'])
            ->when($this->search !== '', function ($query): void {
                $keyword = '%' . trim($this->search) . '%';
                $query->where('name', 'like', $keyword);
            })
            ->orderBy('name')
            ->paginate(10);
    }
};
?>

<div class="space-y-5">
    {{-- HEADER --}}
    <header
        class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div aria-hidden="true"
            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-amber-400/15 blur-2xl dark:bg-amber-500/10">
        </div>

        <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/20">
                    <flux:icon.key class="size-5" />
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-[0.18em] text-amber-600 dark:text-amber-400">
                            Administrasi
                        </span>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="size-1.5 rounded-full bg-amber-500"></span>
                            {{ $this->stats['roles'] }} peran
                        </span>
                    </div>

                    <h2 class="mt-1 font-display text-lg sm:text-xl font-extrabold tracking-tight text-slate-900 dark:text-white truncate">
                        Peran &amp; Akses
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kelola daftar peran dan atur matriks hak akses (permissions) setiap modul aplikasi.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:gap-2.5 shrink-0">
                <div class="rounded-xl border border-amber-200/70 bg-amber-50/70 px-3 py-2 text-center dark:border-amber-900/50 dark:bg-amber-950/30">
                    <div class="text-sm font-bold text-amber-700 dark:text-amber-300">{{ $this->stats['roles'] }}</div>
                    <div class="text-[10px] font-medium text-amber-600/80 dark:text-amber-400/80">Total Peran</div>
                </div>
                <div class="rounded-xl border border-sky-200/70 bg-sky-50/70 px-3 py-2 text-center dark:border-sky-900/50 dark:bg-sky-950/30">
                    <div class="text-sm font-bold text-sky-700 dark:text-sky-300">{{ $this->stats['permissions'] }}</div>
                    <div class="text-[10px] font-medium text-sky-600/80 dark:text-sky-400/80">Hak Akses</div>
                </div>
                <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 text-center dark:border-slate-700 dark:bg-slate-800/40">
                    <div class="text-sm font-bold text-slate-700 dark:text-slate-200">{{ $this->stats['custom_roles'] }}</div>
                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Kustom</div>
                </div>
            </div>
        </div>
    </header>

    {{-- WARNING BANNER --}}
    <div role="alert"
        class="flex items-start gap-3 rounded-2xl border border-amber-200/90 bg-amber-50/80 px-4 py-3 text-xs text-amber-900 shadow-sm dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
        <div class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-600 dark:bg-amber-900/50 dark:text-amber-300">
            <flux:icon.exclamation-triangle class="size-4" />
        </div>
        <div class="min-w-0 leading-relaxed">
            <div class="font-semibold text-amber-950 dark:text-amber-100">
                Perhatian: Perubahan Peran &amp; Hak Akses Berdampak Langsung
            </div>
            <p class="mt-0.5 text-[11px] text-amber-800/90 dark:text-amber-200/80">
                Mengubah izin akses pada peran akan langsung memengaruhi seluruh pengguna yang memiliki peran tersebut.
                Peran sistem (<strong>admin</strong>, <strong>kamtib</strong>, <strong>dok</strong>, <strong>bk</strong>) dikunci agar aturan middleware aplikasi tetap aman, dan peran kustom tidak dapat dihapus selama masih digunakan oleh pengguna.
            </p>
        </div>
    </div>

    {{-- TOOLBAR --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                placeholder="Cari nama peran..." size="sm" />
        </div>

        <div class="shrink-0">
            <flux:button variant="primary" size="sm" icon="plus"
                wire:click="openCreateModal"
                class="w-full sm:w-auto !bg-amber-600 hover:!bg-amber-700 dark:!bg-amber-500 dark:hover:!bg-amber-400 shadow-sm shadow-amber-500/20">
                Tambah Peran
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
                        <th class="px-4 py-3 font-semibold">Nama Peran</th>
                        <th class="px-4 py-3 font-semibold">Tipe</th>
                        <th class="px-4 py-3 font-semibold">Hak Akses</th>
                        <th class="px-4 py-3 font-semibold">Pengguna</th>
                        <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->roles as $role)
                        @php
                            $isProtected = $this->isProtectedRole($role->name);
                            $roleColor = match ($role->name) {
                                'admin' => 'indigo',
                                'kamtib' => 'rose',
                                'dok' => 'emerald',
                                'bk' => 'sky',
                                default => 'amber',
                            };
                        @endphp
                        <tr wire:key="role-{{ $role->id }}"
                            class="group hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors">

                            <td class="px-4 py-3 text-center font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                {{ ($this->roles->firstItem() ?? 1) + $loop->index }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <flux:badge size="sm" :color="$roleColor">
                                        {{ strtoupper($role->name) }}
                                    </flux:badge>
                                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">
                                        ({{ $role->name }})
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                @if ($isProtected)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                        <flux:icon.lock-closed class="size-3" />
                                        Sistem
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">
                                        Kustom
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                <strong>{{ $role->permissions_count }}</strong>
                                <span class="text-slate-400">/ {{ $this->stats['permissions'] }} akses</span>
                            </td>

                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                {{ $role->users_count }} pengguna
                            </td>

                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <flux:button size="xs" variant="ghost" icon="shield-check"
                                        wire:click="openEditModal({{ $role->id }})">
                                        Atur Akses
                                    </flux:button>

                                    @if (! $isProtected)
                                        <flux:button size="xs" variant="ghost" icon="trash"
                                            class="!text-rose-600 hover:!bg-rose-50 dark:!text-rose-400 dark:hover:!bg-rose-950/40"
                                            wire:click="delete({{ $role->id }})"
                                            wire:confirm="Hapus peran '{{ $role->name }}'?" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data peran.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->roles->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $this->roles->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Create / Edit Role & Matriks Hak Akses --}}
    <flux:modal wire:model="showFormModal" class="w-full max-w-2xl !p-0 overflow-hidden rounded-3xl">
        @php
            $isEditingProtected = $editingRoleId !== null && $this->isProtectedRole($name);
            $isAdminRole = $name === 'admin';
        @endphp

        <div class="bg-gradient-to-r from-amber-600 to-orange-500 px-4 py-2.5">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                    <flux:icon.key class="size-3.5 text-white" />
                </div>
                <div>
                    <h3 class="text-[12.5px] font-semibold text-white leading-tight">
                        {{ $editingRoleId ? 'Atur Peran & Hak Akses' : 'Tambah Peran Baru' }}
                    </h3>
                    <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                        Pilih izin akses yang diberikan untuk peran ini
                    </p>
                </div>
            </div>
        </div>

        <form wire:submit="save">
            <div class="px-4 sm:px-5 py-4 space-y-4 text-xs max-h-[70vh] overflow-y-auto">
                <div>
                    <flux:input wire:model="name"
                        label="Nama Peran"
                        placeholder="Contoh: pengasuh atau wali-kelas"
                        :disabled="$isEditingProtected"
                        required
                        size="sm" />
                    @if ($isEditingProtected)
                        <p class="mt-1 text-[10px] text-slate-500 dark:text-zinc-400">
                            Nama peran sistem dikunci agar aturan akses middleware tetap aman.
                        </p>
                    @else
                        <p class="mt-1 text-[10px] text-slate-500 dark:text-zinc-400">
                            Akan dinormalisasi otomatis menjadi huruf kecil dan tanda hubung (slug).
                        </p>
                    @endif
                </div>

                @if ($isAdminRole)
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 px-3 py-2 text-[11px] text-indigo-800 dark:border-indigo-900/50 dark:bg-indigo-950/30 dark:text-indigo-200">
                        Peran <strong>admin</strong> selalu memiliki akses penuh ke seluruh modul sistem.
                    </div>
                @endif

                <div class="space-y-2.5">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-semibold text-slate-700 dark:text-zinc-200">
                            Daftar Hak Akses
                            <span class="font-normal text-slate-400">
                                ({{ count($selectedPermissions) }} / {{ $this->stats['permissions'] }} dipilih)
                            </span>
                        </label>

                        @unless ($isAdminRole)
                            <button type="button" wire:click="toggleAllPermissions"
                                class="text-[10px] font-semibold text-amber-600 hover:text-amber-700 dark:text-amber-400">
                                {{ count($selectedPermissions) === $this->stats['permissions'] && $this->stats['permissions'] > 0 ? 'Hapus Semua' : 'Pilih Semua' }}
                            </button>
                        @endunless
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach ($this->groupedPermissions as $groupKey => $group)
                            @php
                                $groupNames = array_column($group['items'], 'name');
                                $allGroupSelected = empty(array_diff($groupNames, $selectedPermissions));
                            @endphp
                            <div wire:key="perm-group-{{ $groupKey }}"
                                class="rounded-xl border border-slate-200 dark:border-zinc-700 overflow-hidden">
                                <div class="flex items-center justify-between px-3 py-2 bg-slate-50 border-b border-slate-200 dark:bg-zinc-800/70 dark:border-zinc-700">
                                    <span class="text-[11px] font-semibold text-slate-800 dark:text-zinc-200">
                                        {{ $group['label'] }}
                                    </span>

                                    @unless ($isAdminRole)
                                        <button type="button"
                                            wire:click="toggleGroupPermissions('{{ $groupKey }}')"
                                            class="text-[10px] font-medium text-sky-600 hover:text-sky-700 dark:text-sky-400">
                                            {{ $allGroupSelected ? 'Batal' : 'Semua' }}
                                        </button>
                                    @endunless
                                </div>

                                <div class="p-2.5 space-y-1.5">
                                    @foreach ($group['items'] as $item)
                                        <label wire:key="perm-{{ $item['name'] }}"
                                            class="flex items-center gap-2 px-1.5 py-1 rounded-lg hover:bg-slate-50 dark:hover:bg-zinc-800/60 {{ $isAdminRole ? 'opacity-70 cursor-not-allowed' : 'cursor-pointer' }}">
                                            <input type="checkbox"
                                                wire:model.live="selectedPermissions"
                                                value="{{ $item['name'] }}"
                                                @disabled($isAdminRole)
                                                class="rounded border-slate-300 text-amber-600 focus:ring-amber-500 dark:border-zinc-600 dark:bg-zinc-800" />
                                            <div class="min-w-0 leading-tight">
                                                <div class="text-[11px] font-medium text-slate-800 dark:text-zinc-200">
                                                    {{ $item['action'] }}
                                                </div>
                                                <div class="font-mono text-[9.5px] text-slate-400 dark:text-zinc-500 truncate">
                                                    {{ $item['name'] }}
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700 bg-slate-50/50 dark:bg-zinc-900/50">
                <button type="button" wire:click="$set('showFormModal', false)"
                    class="px-4 py-1.5 text-[11px] font-medium rounded-full text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800 border border-slate-300 dark:border-zinc-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-[11px] font-medium rounded-full text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-60 transition">
                    <flux:icon.check class="size-3.5" />
                    <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    </flux:modal>
</div>