<?php

use App\Models\Area;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use \App\Livewire\Concerns\AuthorizesAdmin;

    public ?int $santriId = null;

    public string $nis = '';

    public string $name = '';

    public string $birth_place = '';

    public ?string $birth_date = null;

    public string $address = '';

    public ?int $formal_institution_class_id = null;

    public ?int $area_id = null;

    public string $room_number = '';

    public string $parent_name = '';

    public string $parent_phone_number = '';

    public bool $status = true;

    #[Computed]
    public function classes(): Collection
    {
        return FormalInstitutionClass::query()->orderBy('formal_institution_id')->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function areas(): Collection
    {
        return Area::query()->orderBy('name')->get(['id', 'name']);
    }

    public function load(int $id): void
    {
        $this->authorizeAdmin();

        $this->resetErrorBag();
        $this->resetValidation();

        $santri = Santri::query()->findOrFail($id);
        $this->santriId = $santri->id;
        $this->nis = (string) $santri->nis;
        $this->name = (string) $santri->name;
        $this->birth_place = (string) ($santri->birth_place ?? '');
        $this->birth_date = $santri->birth_date?->toDateString();
        $this->address = (string) ($santri->address ?? '');
        $this->formal_institution_class_id = $santri->formal_institution_class_id;
        $this->area_id = $santri->area_id;
        $this->room_number = (string) ($santri->room_number ?? '');
        $this->parent_name = (string) ($santri->parent_name ?? '');
        $this->parent_phone_number = (string) ($santri->parent_phone_number ?? '');
        $this->status = (bool) $santri->status;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate([
            'nis' => [
                'required',
                'string',
                'max:50',
                Rule::unique('santris', 'nis')
                    ->whereNull('deleted_at')
                    ->ignore($this->santriId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:255'],
            'formal_institution_class_id' => ['required', 'integer', 'exists:formal_institution_classes,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'room_number' => ['nullable', 'string', 'max:20'],
            'parent_name' => ['nullable', 'string', 'max:150'],
            'parent_phone_number' => ['nullable', 'string', 'max:30'],
            'status' => ['boolean'],
        ], [
            'nis.required' => 'NIS wajib diisi.',
            'nis.unique' => 'NIS sudah terdaftar.',
            'name.required' => 'Nama santri wajib diisi.',
            'formal_institution_class_id.required' => 'Kelas wajib dipilih.',
            'area_id.required' => 'Asrama/area wajib dipilih.',
        ]);

        try {
            $santri = Santri::query()->findOrFail($this->santriId);
            $santri->update($validated);

            Flux::toast(text: 'Data santri berhasil diperbarui.', variant: 'success');

            $this->reset();
            $this->status = true;
            $this->resetValidation();
            $this->dispatch('santri-saved');
            $this->dispatch('close-edit-santri');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal memperbarui data santri.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-santri.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-santri.window="show = false"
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
                class="flex max-h-[92vh] w-full sm:max-w-lg flex-col overflow-hidden
                       bg-white dark:bg-zinc-900 rounded-t-3xl sm:rounded-3xl shadow-2xl
                       border border-slate-200 dark:border-zinc-700"
                @click.stop>

                {{-- HEADER --}}
                <div class="shrink-0 bg-gradient-to-r from-sky-600 to-sky-500 px-4 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center shrink-0">
                                <flux:icon.pencil-square class="size-3.5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">
                                    Ubah Santri
                                </h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">
                                    Perbarui biodata, penempatan, dan kontak wali
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center
                                   text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 py-3 space-y-3">
                        <div wire:loading wire:target="load" class="space-y-3 py-2">
                            <div class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-8 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-10 w-full animate-pulse rounded-lg bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <div wire:loading.remove wire:target="load" class="space-y-3">
                            {{-- Identitas --}}
                            <section class="space-y-2.5">
                                <header class="flex items-center gap-1.5">
                                    <flux:icon.identification class="size-3 text-sky-600 dark:text-sky-400" />
                                    <h4 class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                        Identitas Santri
                                    </h4>
                                    <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                                </header>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <flux:input wire:model="nis" label="NIS" placeholder="20260005" required size="sm" />
                                    <flux:input wire:model="name" label="Nama Lengkap" placeholder="Nama santri" required size="sm" />
                                    <flux:input wire:model="birth_place" label="Tempat Lahir" placeholder="Sumenep" size="sm" />
                                    <flux:input type="date" wire:model="birth_date" label="Tanggal Lahir" size="sm" />
                                    <flux:input wire:model="address" label="Alamat" placeholder="Alamat lengkap" size="sm" />
                                </div>
                            </section>

                            {{-- Penempatan --}}
                            <section class="space-y-2.5">
                                <header class="flex items-center gap-1.5">
                                    <flux:icon.building-office-2 class="size-3 text-sky-600 dark:text-sky-400" />
                                    <h4 class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                        Penempatan
                                    </h4>
                                    <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                                </header>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <flux:select wire:model="formal_institution_class_id" label="Kelas" required size="sm">
                                        <flux:select.option value="">Pilih kelas...</flux:select.option>
                                        @foreach ($this->classes as $class)
                                            <flux:select.option value="{{ $class->id }}">{{ $class->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>

                                    <flux:select wire:model="area_id" label="Asrama / Area" required size="sm">
                                        <flux:select.option value="">Pilih asrama...</flux:select.option>
                                        @foreach ($this->areas as $area)
                                            <flux:select.option value="{{ $area->id }}">{{ $area->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>

                                    <flux:input wire:model="room_number" label="Nomor Kamar" placeholder="01" size="sm" />
                                </div>
                            </section>

                            {{-- Wali & Status --}}
                            <section class="space-y-2.5">
                                <header class="flex items-center gap-1.5">
                                    <flux:icon.phone class="size-3 text-sky-600 dark:text-sky-400" />
                                    <h4 class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">
                                        Kontak Wali & Status
                                    </h4>
                                    <div class="flex-1 h-px bg-slate-200 dark:bg-zinc-700"></div>
                                </header>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <flux:input wire:model="parent_name" label="Nama Wali" placeholder="Nama orang tua / wali" size="sm" />
                                    <flux:input wire:model="parent_phone_number" label="No. HP Wali" placeholder="0812..." size="sm" />
                                </div>

                                <label class="flex items-center gap-2 cursor-pointer select-none p-2.5 rounded-xl bg-slate-50 dark:bg-zinc-800/40 border border-slate-200 dark:border-zinc-700/60">
                                    <input type="checkbox" wire:model="status"
                                        class="rounded border-slate-300 dark:border-zinc-600 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5" />
                                    <span class="text-[11px] font-medium text-slate-700 dark:text-zinc-300">Status Santri Aktif</span>
                                </label>
                            </section>
                        </div>
                    </div>

                    {{-- FOOTER --}}
                    <div class="shrink-0 flex items-center justify-end gap-2
                                px-4 py-2.5 border-t border-slate-200 dark:border-zinc-700
                                bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full
                                   text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800
                                   border border-slate-300 dark:border-zinc-600
                                   hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                            Batal
                        </button>

                        <button type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save,load"
                            class="inline-flex items-center justify-center gap-1.5
                                   px-4 py-1.5 text-[11px] font-medium rounded-full text-white
                                   bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 disabled:cursor-wait
                                   transition-all duration-150">
                            <svg wire:loading wire:target="save" class="animate-spin size-3" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25"/>
                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
                            </svg>
                            <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                            <span wire:loading wire:target="save">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>