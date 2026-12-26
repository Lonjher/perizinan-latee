<?php

use App\Livewire\Forms\SantriPermissionForm;
use App\Models\Anamnesia;
use App\Models\Santri;
use App\Models\SantriPermissionType;
use App\Models\ServiceType;
use App\Services\SantriPermissionService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public SantriPermissionForm $form;

    public string $search = '';

    public function mount(): void
    {
        $this->form->start_date = now()->toDateString();

        $user = auth()->user();
        if ($user?->hasRole('dok') && ! $user->hasRole('admin')) {
            $this->form->is_sick = true;
            $this->form->updatedIsSick(true);
        } elseif ($user?->hasRole('kamtib') && ! $user->hasRole('admin')) {
            $this->form->is_sick = false;
            $this->form->updatedIsSick(false);
        }
    }

    #[Computed]
    public function canToggleIsSick(): bool
    {
        $user = auth()->user();

        return (bool) $user?->hasRole('admin');
    }

    public function setIsSick(bool $value): void
    {
        if (! $this->canToggleIsSick) {
            return;
        }

        $this->form->is_sick = $value;
        $this->form->updatedIsSick($value);

        if ($value) {
            $this->form->santri_permission_type_id = null;
        }

        $this->resetValidation();
    }

    public function addAnamnesiaRow(): void
    {
        $this->form->anamnesias[] = [
            'anamnesia_id' => '',
            'notes' => '',
        ];
    }

    public function removeAnamnesiaRow(int $index): void
    {
        unset($this->form->anamnesias[$index]);
        $this->form->anamnesias = array_values($this->form->anamnesias);
    }

    public function selectSantri(int $id, SantriPermissionService $service): bool
    {
        if ($service->hasOngoingPermission($id)) {
            Flux::toast(
                text: 'Santri ini masih memiliki perizinan aktif atau menunggu verifikasi.',
                variant: 'warning'
            );

            return false;
        }

        $this->form->santri_id = $id;
        $this->resetValidation('form.santri_id');

        return true;
    }

    public function clearSantri(): void
    {
        $this->form->santri_id = null;
        $this->search = '';
        $this->resetValidation();
    }

    public function resetForm(): void
    {
        $this->form->reset();
        $this->form->start_date = now()->toDateString();

        $user = auth()->user();
        if ($user?->hasRole('dok') && ! $user->hasRole('admin')) {
            $this->form->is_sick = true;
            $this->form->updatedIsSick(true);
        } elseif ($user?->hasRole('kamtib') && ! $user->hasRole('admin')) {
            $this->form->is_sick = false;
            $this->form->updatedIsSick(false);
        }

        $this->reset('search');
        $this->resetValidation();
    }

    #[Computed]
    public function suggestions(): Collection
    {
        $keyword = trim($this->search);

        if (mb_strlen($keyword) < 2) {
            return new Collection();
        }

        return Santri::query()
            ->with(['area:id,name', 'formalInstitutionClass:id,name'])
            ->where('status', true)
            ->where(function ($query) use ($keyword): void {
                $query->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('nis', 'like', '%' . $keyword . '%');
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'nis', 'name', 'area_id', 'room_number', 'formal_institution_class_id']);
    }

    #[Computed]
    public function permissionTypes(): Collection
    {
        return SantriPermissionType::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function serviceTypes(): Collection
    {
        return ServiceType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function anamnesias(): Collection
    {
        return Anamnesia::query()->orderBy('name')->get(['id', 'name']);
    }

    public function save(SantriPermissionService $service): void
    {
        $user = auth()->user();
        if ($user?->hasRole('dok') && ! $user->hasRole('admin')) {
            $this->form->is_sick = true;
        } elseif ($user?->hasRole('kamtib') && ! $user->hasRole('admin')) {
            $this->form->is_sick = false;
        }

        $this->authorize('create', [\App\Models\SantriPermission::class, $this->form->is_sick]);

        if ($this->form->is_sick) {
            $this->form->santri_permission_type_id = null;
        }

        try {
            $this->form->store($service);

            Flux::toast(text: 'Pengajuan perizinan santri berhasil disimpan.', variant: 'success');

            $this->resetForm();
            $this->dispatch('permission-saved');
            $this->dispatch('close-create-permission');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\InvalidArgumentException $e) {
            Flux::toast(text: $e->getMessage(), variant: 'warning');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal menyimpan pengajuan perizinan.', variant: 'danger');
        }
    }
};
?>

<div x-data="{
        show: false,
        step: 'search',
        selected: null,
        open() {
            this.show = true;
            this.step = 'search';
            this.selected = null;
            this.$nextTick(() => this.$refs.searchInput?.focus());
        },
        close() {
            this.show = false;
        },
        async chooseSantri(santri) {
            const allowed = await $wire.selectSantri(santri.id);
            if (! allowed) {
                return;
            }
            this.selected = santri;
            this.step = 'form';
        },
        backToSearch() {
            this.step = 'search';
            this.selected = null;
            $wire.clearSantri();
            this.$nextTick(() => this.$refs.searchInput?.focus());
        }
    }" x-on:open-create-permission.window="open()" x-on:close-create-permission.window="close()"
    x-on:keydown.escape.window="if (show) close()">

    <template x-teleport="body">
        <div x-show="show" x-cloak x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 backdrop-blur-[2px]"
            @click.self="close()">

            {{-- STEP 1: CARI SANTRI --}}
            <div x-show="show && step === 'search'" x-transition:enter="transition ease-out duration-250 transform"
                x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95" class="flex max-h-[88vh] w-full sm:max-w-md flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700" @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.magnifying-glass class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Cari Santri</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Langkah 1 dari 2 · Pilih
                                    santri yang akan izin</p>
                            </div>
                        </div>
                        <button type="button" @click="close()" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <div class="p-4 space-y-3">
                    <div class="relative">
                        <input x-ref="searchInput" type="text" wire:model.live.debounce.250ms="search"
                            placeholder="Ketik nama atau NIS santri (min. 2 huruf)..."
                            class="w-full rounded-xl border border-slate-300 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800/70
                                   pl-9 pr-9 py-2.5 text-xs text-slate-900 dark:text-white placeholder:text-slate-400
                                   focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 focus:outline-none transition" />
                        <flux:icon.magnifying-glass
                            class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 size-4 text-slate-400" />
                        <svg wire:loading wire:target="search"
                            class="animate-spin absolute right-3 top-1/2 -translate-y-1/2 size-4 text-sky-500"
                            viewBox="0 0 24 24" fill="none">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                            <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                        </svg>
                    </div>

                    <div class="max-h-72 overflow-y-auto space-y-1.5 pr-0.5">
                        @if (mb_strlen(trim($search)) < 2)
                            <div class="py-8 text-center">
                                <flux:icon.user-circle class="mx-auto size-8 text-slate-300 dark:text-zinc-700" />
                                <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400">
                                    Ketik minimal 2 karakter nama atau NIS untuk menampilkan saran santri.
                                </p>
                            </div>
                        @else
                            @forelse ($this->suggestions as $santri)
                                @php
                                    $santriPayload = [
                                        'id' => $santri->id,
                                        'name' => $santri->name,
                                        'nis' => $santri->nis,
                                        'class' => $santri->formalInstitutionClass?->name ?? '—',
                                        'area' => $santri->area?->name ?? '—',
                                        'room' => $santri->room_number,
                                    ];
                                @endphp
                                <button type="button" wire:key="suggest-santri-{{ $santri->id }}"
                                    @click="chooseSantri(@js($santriPayload))" class="w-full flex items-center justify-between gap-3 rounded-xl border border-slate-200/80 dark:border-zinc-700/80
                                                   bg-white dark:bg-zinc-800/50 px-3 py-2.5 text-left
                                                   hover:border-sky-400 hover:bg-sky-50/70 dark:hover:border-sky-500/60 dark:hover:bg-sky-950/30
                                                   transition-all duration-150 group">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div
                                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-100 text-sky-700 dark:bg-sky-900/50 dark:text-sky-300 font-bold text-xs">
                                            {{ strtoupper(mb_substr($santri->name, 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div
                                                class="truncate text-xs font-semibold text-slate-900 dark:text-white group-hover:text-sky-700 dark:group-hover:text-sky-300">
                                                {{ $santri->name }}
                                            </div>
                                            <div
                                                class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 dark:text-zinc-400">
                                                <span class="font-mono">{{ $santri->nis }}</span>
                                                <span>·</span>
                                                <span>{{ $santriPayload['class'] }}</span>
                                                <span>·</span>
                                                <span>{{ $santriPayload['area'] }}@if($santri->room_number) (Kmr
                                                {{ $santri->room_number }})@endif</span>
                                            </div>
                                        </div>
                                    </div>
                                    <flux:icon.chevron-right
                                        class="size-4 shrink-0 text-slate-300 group-hover:text-sky-500 transition-colors" />
                                </button>
                            @empty
                                <div class="py-8 text-center">
                                    <flux:icon.exclamation-circle class="mx-auto size-8 text-slate-300 dark:text-zinc-700" />
                                    <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400">
                                        Santri dengan kata kunci <span class="font-semibold">"{{ $search }}"</span> tidak
                                        ditemukan.
                                    </p>
                                </div>
                            @endforelse
                        @endif
                    </div>
                </div>
            </div>

            {{-- STEP 2: FORM DETAIL PERIZINAN (LEBIH LEBAR: sm:max-w-2xl) --}}
            <div x-show="show && step === 'form'" x-transition:enter="transition ease-out duration-250 transform"
                x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95" class="flex max-h-[92vh] w-full sm:max-w-2xl flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700" @click.stop>

                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <button type="button" @click="backToSearch()" aria-label="Kembali"
                                class="w-7 h-7 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center shrink-0 text-white transition-colors">
                                <flux:icon.arrow-left class="size-3.5" />
                            </button>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Detail Perizinan</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Langkah 2 dari 2 · Lengkapi
                                    formulir izin</p>
                            </div>
                        </div>
                        <button type="button" @click="close()" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-3.5 space-y-3.5">
                        {{-- Kartu Santri Terpilih --}}
                        <div
                            class="flex items-center justify-between gap-3 rounded-2xl border border-sky-200/80 bg-sky-50/70 p-3 dark:border-sky-900/60 dark:bg-sky-950/30">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white font-bold text-xs"
                                    x-text="selected ? selected.name.charAt(0).toUpperCase() : ''"></div>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-slate-900 dark:text-white"
                                        x-text="selected?.name"></div>
                                    <div
                                        class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-600 dark:text-sky-200/80">
                                        <span class="font-mono" x-text="selected?.nis"></span>
                                        <span>·</span>
                                        <span x-text="selected?.class"></span>
                                        <span>·</span>
                                        <span
                                            x-text="selected?.area + (selected?.room ? ' (Kmr ' + selected.room + ')' : '')"></span>
                                    </div>
                                </div>
                            </div>
                            <button type="button" @click="backToSearch()"
                                class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-medium text-sky-700 bg-white border border-sky-200 hover:bg-sky-100 dark:bg-zinc-900 dark:border-sky-800 dark:text-sky-300 transition">
                                Ganti
                            </button>
                        </div>

                        <label
                            class="group flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 cursor-pointer select-none transition-all duration-150
                                        {{ $form->is_home
                                    ? 'border-sky-400 bg-sky-50/80 dark:border-sky-600/70 dark:bg-sky-950/40'
                                    : 'border-slate-200 bg-white hover:border-slate-300 dark:border-zinc-700 dark:bg-zinc-800/50 dark:hover:border-zinc-600' }}">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg transition-colors
                                                {{ $form->is_home
                                        ? 'bg-sky-500 text-white shadow-sm shadow-sky-500/30'
                                        : 'bg-slate-100 text-slate-500 dark:bg-zinc-700 dark:text-zinc-400' }}">
                                    <flux:icon.home class="size-4" />
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-slate-900 dark:text-white leading-tight">
                                        Pulang ke Rumah
                                    </div>
                                    <div class="text-[10px] text-slate-500 dark:text-zinc-400 mt-0.5 leading-tight">
                                        {{ $form->is_home ? 'Santri diizinkan pulang' : 'Santri tetap di lingkungan pondok' }}
                                    </div>
                                </div>
                            </div>

                            <div class="relative shrink-0">
                                <input type="checkbox" wire:model.live="form.is_home" class="sr-only peer" />
                                <div
                                    class="h-5 w-9 rounded-full bg-slate-300 dark:bg-zinc-600 transition-colors peer-checked:bg-sky-600">
                                </div>
                                <div
                                    class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4">
                                </div>
                            </div>
                        </label>

                        {{-- Toggle Kategori & Pulang --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 items-center">
                            <div class="grid grid-cols-2 gap-2 sm:col-span-2">
                                <button type="button" wire:click="setIsSick(false)"
                                    class="rounded-xl border px-3 py-2 text-xs font-semibold transition-all"
                                    :class="!$wire.form.is_sick
                                        ? 'border-sky-500 bg-sky-50 text-sky-700 dark:bg-sky-950/40 dark:text-sky-300'
                                        : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-zinc-700 dark:text-zinc-400'">
                                    Izin Non-Sakit
                                </button>
                                <button type="button" wire:click="setIsSick(true)"
                                    class="rounded-xl border px-3 py-2 text-xs font-semibold transition-all"
                                    :class="$wire.form.is_sick
                                        ? 'border-rose-500 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300'
                                        : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-zinc-700 dark:text-zinc-400'">
                                    Izin Sakit
                                </button>
                            </div>
                        </div>

                        {{-- Jenis Izin: HANYA untuk Izin Non-Sakit --}}
                        @if (!$form->is_sick)
                            <flux:select wire:model="form.santri_permission_type_id" label="Jenis Izin (Opsional)"
                                size="sm">
                                <flux:select.option value="">Pilih jenis izin...</flux:select.option>
                                @foreach ($this->permissionTypes as $type)
                                    <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif

                        {{-- Section Khusus Sakit: Layanan & Banyak Anamnesa --}}
                        @if ($form->is_sick)
                            <div
                                class="rounded-2xl border border-rose-200/80 bg-rose-50/40 p-3.5 space-y-3 dark:border-rose-900/50 dark:bg-rose-950/20">
                                <flux:select wire:model="form.service_type_id" label="Jenis Layanan Kesehatan" required
                                    size="sm">
                                    <flux:select.option value="">Pilih layanan...</flux:select.option>
                                    @foreach ($this->serviceTypes as $service)
                                        <flux:select.option value="{{ $service->id }}">{{ $service->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-semibold text-slate-700 dark:text-zinc-200">
                                            Anamnesa ({{ count($form->anamnesias) }})
                                        </span>
                                        <button type="button" wire:click="addAnamnesiaRow" wire:loading.attr="disabled"
                                            wire:target="addAnamnesiaRow"
                                            class="inline-flex items-center gap-1 rounded-full bg-white dark:bg-zinc-800 px-2.5 py-1 text-[10px] font-medium text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 hover:bg-rose-50 disabled:opacity-50 transition">
                                            <flux:icon.plus class="size-3" />
                                            Tambah Anamnesa
                                        </button>
                                    </div>

                                    @foreach ($form->anamnesias as $index => $row)
                                        <div wire:key="create-anamnesia-row-{{ $index }}-{{ count($form->anamnesias) }}"
                                            class="rounded-xl border border-slate-200/80 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-2.5 space-y-2">
                                            <div class="flex items-start gap-2">
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 flex-1 min-w-0">
                                                    <div>
                                                        <flux:select wire:model="form.anamnesias.{{ $index }}.anamnesia_id"
                                                            size="sm" required>
                                                            <flux:select.option value="">Pilih anamnesa #{{ $index + 1 }}...
                                                            </flux:select.option>
                                                            @foreach ($this->anamnesias as $anamnesia)
                                                                <flux:select.option value="{{ $anamnesia->id }}">
                                                                    {{ $anamnesia->name }}</flux:select.option>
                                                            @endforeach
                                                        </flux:select>
                                                        @error("form.anamnesias.{$index}.anamnesia_id")
                                                            <p class="mt-1 text-[10px] text-rose-600 dark:text-rose-400">
                                                                {{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                    <flux:input wire:model="form.anamnesias.{{ $index }}.notes"
                                                        placeholder="Catatan keluhan (opsional)" size="sm" />
                                                </div>

                                                @if (count($form->anamnesias) > 1)
                                                    <button type="button" wire:click="removeAnamnesiaRow({{ $index }})"
                                                        class="mt-0.5 shrink-0 p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition"
                                                        aria-label="Hapus baris">
                                                        <flux:icon.trash class="size-3.5" />
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                    @error('form.anamnesias')
                                        <p class="text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        @endif

                        {{-- Tanggal: Hanya Mulai & Estimasi Selesai --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <flux:input type="date" wire:model="form.start_date" label="Tanggal Mulai" required
                                size="sm" />
                            <flux:input type="date" wire:model="form.last_date" label="Tanggal Selesai (Opsional)"
                                size="sm" />
                        </div>

                        {{-- Label Kondisional: Keperluan vs Catatan --}}
                        <flux:textarea
                            wire:model="form.note_necessity"
                            label="{{ $form->is_sick ? 'Catatan' : 'Keperluan' }}"
                            rows="3"
                            placeholder="{{ $form->is_sick ? 'Tuliskan catatan kondisi atau tindak lanjut santri...' : 'Tuliskan keperluan izin santri...' }}" />

                        {{-- Data Pemohon --}}
                        <div
                            class="rounded-2xl border border-slate-200 dark:border-zinc-700/80 bg-slate-50/60 dark:bg-zinc-800/40 p-3 space-y-2.5">
                            <p class="text-[11px] font-semibold text-slate-700 dark:text-zinc-200">Data Pemohon
                                (Opsional)</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <flux:input wire:model="form.applicant_name" label="Nama Pemohon" size="sm" />
                                <flux:input wire:model="form.applicant_family_status" label="Hubungan Keluarga"
                                    placeholder="Ayah / Wali" size="sm" />
                                <flux:input wire:model="form.applicant_phone_number" label="No. HP Pemohon"
                                    placeholder="08xxxxxxxxxx" size="sm" />
                            </div>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="shrink-0 flex items-center justify-end gap-2
                                px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700
                                bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="close()" class="px-4 py-1.5 text-[11px] font-medium rounded-full
                                   text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800
                                   border border-slate-300 dark:border-zinc-600
                                   hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                            Batal
                        </button>

                        <button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex items-center justify-center gap-1.5
                                   px-4 py-1.5 text-[11px] font-medium rounded-full text-white
                                   bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 disabled:cursor-wait
                                   transition-all duration-150">
                            <svg wire:loading wire:target="save" class="animate-spin size-3" viewBox="0 0 24 24"
                                fill="none">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4"
                                    stroke-linecap="round" />
                            </svg>
                            <span wire:loading.remove wire:target="save">Simpan Perizinan</span>
                            <span wire:loading wire:target="save">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>