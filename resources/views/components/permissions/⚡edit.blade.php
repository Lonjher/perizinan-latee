<?php

use App\Enums\RegulationStatus;
use App\Livewire\Forms\SantriPermissionForm;
use App\Models\Anamnesia;
use App\Models\SantriPermission;
use App\Models\SantriPermissionType;
use App\Models\ServiceType;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Spatie\Enum\Laravel\Rules\EnumRule;

new class extends Component {
    public SantriPermissionForm $form;

    public ?int $permissionId = null;

    public string $santriName = '';

    public string $santriNis = '';

    public string $santriClass = '—';

    public string $santriArea = '—';

    public ?string $santriRoom = null;

    public bool $originalIsHome = false;

    public function setIsSick(bool $value): void
    {
        if (! auth()->user()?->hasRole('admin')) {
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

    public function load(int $id): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->form->reset();

        $permission = SantriPermission::query()
            ->with([
                'santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                'santri.area:id,name',
                'santri.formalInstitutionClass:id,name',
                'anamnesias:id,name',
            ])
            ->findOrFail($id);
        $this->authorize('update', $permission);

        $this->permissionId = $permission->id;
        $this->santriName = $permission->santri?->name ?? '—';
        $this->santriNis = $permission->santri?->nis ?? '—';
        $this->santriClass = $permission->santri?->formalInstitutionClass?->name ?? '—';
        $this->santriArea = $permission->santri?->area?->name ?? '—';
        $this->santriRoom = $permission->santri?->room_number;

        $this->form->santri_id = $permission->santri_id;
        $this->form->is_sick = (bool) $permission->is_sick;
        $this->form->is_home = (bool) $permission->is_home;
        $this->originalIsHome = (bool) $permission->is_home;
        $this->form->service_type_id = $permission->service_type_id;
        $this->form->santri_permission_type_id = $permission->santri_permission_type_id;
        $this->form->note_necessity = $permission->note_necessity;
        $this->form->start_date = $permission->start_date?->toDateString();
        $this->form->last_date = $permission->last_date?->toDateString();
        $this->form->tp_to_p_date = $permission->tp_to_p_date?->toDateString();
        $this->form->applicant_name = $permission->applicant_name;
        $this->form->applicant_family_status = $permission->applicant_family_status;
        $this->form->applicant_phone_number = $permission->applicant_phone_number;
        $this->form->regulation_status = $permission->regulation_status instanceof RegulationStatus
            ? $permission->regulation_status->value
            : (string) $permission->regulation_status;
        $this->form->rejection_excuse = $permission->rejection_excuse;

        $this->form->anamnesias = $permission->anamnesias
            ->map(fn ($item): array => [
                'anamnesia_id' => (string) $item->id,
                'notes' => (string) ($item->pivot?->notes ?? ''),
            ])
            ->values()
            ->all();

        if ($this->form->is_sick && empty($this->form->anamnesias)) {
            $this->addAnamnesiaRow();
        }
    }

    public function save(): void
    {
        $permission = SantriPermission::query()->findOrFail($this->permissionId);
        $this->authorize('update', $permission);

        if (! $this->form->is_sick) {
            $this->form->service_type_id = null;
            $this->form->anamnesias = [];
        } else {
            $this->form->santri_permission_type_id = null;
        }

        try {
            $validated = $this->validate([
                'form.santri_id' => ['required', 'integer', Rule::exists('santris', 'id')->whereNull('deleted_at')],
                'form.is_sick' => ['required', 'boolean'],
                'form.is_home' => ['required', 'boolean'],
                'form.service_type_id' => [
                    $this->form->is_sick ? 'required' : 'nullable',
                    'integer',
                    Rule::exists('service_types', 'id')->where('is_active', true)->whereNull('deleted_at'),
                ],
                'form.santri_permission_type_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('santri_permission_types', 'id')->whereNull('deleted_at'),
                ],
                'form.note_necessity' => ['nullable', 'string', 'max:1000'],
                'form.start_date' => ['required', 'date'],
                'form.last_date' => ['nullable', 'date', 'after_or_equal:form.start_date'],
                'form.applicant_name' => ['nullable', 'string', 'max:255'],
                'form.applicant_family_status' => ['nullable', 'string', 'max:100'],
                'form.applicant_phone_number' => ['nullable', 'string', 'max:30'],
                'form.regulation_status' => ['required', new EnumRule(RegulationStatus::class)],
                'form.rejection_excuse' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::requiredIf(fn () => $this->form->regulation_status === RegulationStatus::DITOLAK()->value),
                ],
                'form.anamnesias' => [$this->form->is_sick ? 'required' : 'nullable', 'array', $this->form->is_sick ? 'min:1' : 'max:0'],
                'form.anamnesias.*.anamnesia_id' => [
                    $this->form->is_sick ? 'required' : 'nullable',
                    'integer',
                    'distinct',
                    Rule::exists('anamnesias', 'id')->whereNull('deleted_at'),
                ],
                'form.anamnesias.*.notes' => ['nullable', 'string', 'max:1000'],
            ]);

            $data = $validated['form'];
            $transitionedToHome = ! (bool) $permission->is_home && (bool) $data['is_home'];
            $tpToPDate = $permission->tp_to_p_date?->toDateString();
            $regulationStatus = RegulationStatus::from($data['regulation_status']);

            if ($transitionedToHome) {
                $tpToPDate = $tpToPDate ?? now()->toDateString();
                if ((bool) $data['is_sick']) {
                    $regulationStatus = RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB();
                }
            }

            $updatePayload = [
                'is_sick' => $data['is_sick'],
                'is_home' => $data['is_home'],
                'service_type_id' => $data['is_sick'] ? $data['service_type_id'] : null,
                'santri_permission_type_id' => ! $data['is_sick'] ? ($data['santri_permission_type_id'] ?? null) : null,
                'note_necessity' => $data['note_necessity'] ?? null,
                'start_date' => $data['start_date'],
                'last_date' => $data['last_date'] ?? null,
                'tp_to_p_date' => $tpToPDate,
                'applicant_name' => $data['applicant_name'] ?? null,
                'applicant_family_status' => $data['applicant_family_status'] ?? null,
                'applicant_phone_number' => $data['applicant_phone_number'] ?? null,
                'regulation_status' => $regulationStatus,
                'rejection_excuse' => $data['rejection_excuse'] ?? null,
            ];

            // Sinkronkan effective_end_date jika belum ada riwayat perpanjangan
            if (! $permission->extensions()->exists()) {
                $updatePayload['effective_end_date'] = $data['last_date'] ?? null;
            }

            $permission->update($updatePayload);

            $syncData = [];
            if ($data['is_sick']) {
                foreach ($data['anamnesias'] ?? [] as $row) {
                    $syncData[(int) $row['anamnesia_id']] = ['notes' => $row['notes'] ?? null];
                }
            }
            $permission->anamnesias()->sync($syncData);

            Flux::toast(
                text: $transitionedToHome
                    ? ((bool) $data['is_sick']
                        ? 'Perizinan dialihkan ke Pulang (TP → P) dan menunggu verifikasi KAMTIB.'
                        : 'Perizinan dialihkan ke Pulang (TP → P).')
                    : 'Perizinan santri berhasil diperbarui.',
                variant: 'success'
            );

            $this->dispatch('permission-saved');
            $this->dispatch('close-edit-permission');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(text: 'Gagal memperbarui perizinan santri.', variant: 'danger');
        }
    }
};
?>

<div x-data="{ show: false }"
    x-on:open-edit-permission.window="show = true; $wire.load($event.detail.id)"
    x-on:close-edit-permission.window="show = false"
    x-on:keydown.escape.window="if (show) show = false">

    <template x-teleport="body">
        <div x-show="show" x-cloak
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
                class="flex max-h-[92vh] w-full sm:max-w-2xl flex-col overflow-hidden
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
                                <h3 class="text-[12.5px] font-semibold text-white leading-tight">Ubah Perizinan</h3>
                                <p class="text-[10px] text-white/75 mt-0.5 leading-tight">Perbarui rincian pengajuan izin</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" aria-label="Tutup"
                            class="shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <flux:icon.x-mark class="size-3" />
                        </button>
                    </div>
                </div>

                {{-- BODY --}}
                <form wire:submit="save" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-3.5 space-y-3.5">
                        <div wire:loading wire:target="load" class="space-y-3 py-2">
                            <div class="h-14 w-full animate-pulse rounded-2xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-12 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-9 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                            <div class="h-20 w-full animate-pulse rounded-xl bg-slate-200/70 dark:bg-zinc-800"></div>
                        </div>

                        <div wire:loading.remove wire:target="load" class="space-y-3.5">
                            {{-- Kartu Santri --}}
                            <div class="flex items-center gap-2.5 rounded-2xl border border-sky-200/80 bg-sky-50/70 p-3 dark:border-sky-900/60 dark:bg-sky-950/30">
                                <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white font-bold text-xs">
                                    {{ strtoupper(mb_substr($santriName, 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-slate-900 dark:text-white">{{ $santriName }}</div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-600 dark:text-sky-200/80">
                                        <span class="font-mono">{{ $santriNis }}</span>
                                        <span>·</span>
                                        <span>{{ $santriClass }}</span>
                                        <span>·</span>
                                        <span>{{ $santriArea }}@if($santriRoom) (Kmr {{ $santriRoom }})@endif</span>
                                    </div>
                                </div>
                            </div>

                            {{-- Toggle Pulang ke Rumah --}}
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
                                    <div class="h-5 w-9 rounded-full bg-slate-300 dark:bg-zinc-600 transition-colors peer-checked:bg-sky-600"></div>
                                    <div class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></div>
                                </div>
                            </label>

                            @if (! $originalIsHome && $form->is_home)
                                <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-3 py-2 text-[11px] text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                                    <strong>Peralihan Tidak Pulang → Pulang:</strong>
                                    tanggal peralihan (<code>tp_to_p_date</code>) akan dicatat otomatis saat disimpan tanpa membuat data baru.
                                    @if ($form->is_sick)
                                        Status akan berubah ke <strong>Menunggu Verifikasi KAMTIB</strong>.
                                    @endif
                                </div>
                            @elseif ($form->tp_to_p_date)
                                <div class="rounded-xl border border-amber-200/70 bg-amber-50/40 px-3 py-1.5 text-[10.5px] text-amber-700 dark:border-amber-900/40 dark:bg-amber-950/20 dark:text-amber-300">
                                    Riwayat: dialihkan dari Tidak Pulang → Pulang pada
                                    <strong>{{ \Illuminate\Support\Carbon::parse($form->tp_to_p_date)->format('d/m/Y') }}</strong>.
                                </div>
                            @endif

                            {{-- Toggle Kategori --}}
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
                            @if (! $form->is_sick)
                                <flux:select wire:model="form.santri_permission_type_id" label="Jenis Izin (Opsional)" size="sm">
                                    <flux:select.option value="">Pilih jenis izin...</flux:select.option>
                                    @foreach ($this->permissionTypes as $type)
                                        <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @endif

                            {{-- Section Khusus Sakit: Layanan & Banyak Anamnesa --}}
                            @if ($form->is_sick)
                                <div class="rounded-2xl border border-rose-200/80 bg-rose-50/40 p-3.5 space-y-3 dark:border-rose-900/50 dark:bg-rose-950/20">
                                    <flux:select wire:model="form.service_type_id" label="Jenis Layanan Kesehatan" required size="sm">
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
                                            <button type="button" wire:click="addAnamnesiaRow"
                                                wire:loading.attr="disabled" wire:target="addAnamnesiaRow"
                                                class="inline-flex items-center gap-1 rounded-full bg-white dark:bg-zinc-800 px-2.5 py-1 text-[10px] font-medium text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 hover:bg-rose-50 disabled:opacity-50 transition">
                                                <flux:icon.plus class="size-3" />
                                                Tambah Anamnesa
                                            </button>
                                        </div>

                                        @foreach ($form->anamnesias as $index => $row)
                                            <div wire:key="edit-anamnesia-row-{{ $index }}-{{ count($form->anamnesias) }}"
                                                class="rounded-xl border border-slate-200/80 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-2.5 space-y-2">
                                                <div class="flex items-start gap-2">
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 flex-1 min-w-0">
                                                        <div>
                                                            <flux:select wire:model="form.anamnesias.{{ $index }}.anamnesia_id" size="sm" required>
                                                                <flux:select.option value="">Pilih anamnesa #{{ $index + 1 }}...</flux:select.option>
                                                                @foreach ($this->anamnesias as $anamnesia)
                                                                    <flux:select.option value="{{ $anamnesia->id }}">{{ $anamnesia->name }}</flux:select.option>
                                                                @endforeach
                                                            </flux:select>
                                                            @error("form.anamnesias.{$index}.anamnesia_id")
                                                                <p class="mt-1 text-[10px] text-rose-600 dark:text-rose-400">{{ $message }}</p>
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

                            {{-- Tanggal --}}
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <flux:input type="date" wire:model="form.start_date" label="Tanggal Mulai" required size="sm" />
                                <flux:input type="date" wire:model="form.last_date" label="Tanggal Selesai (Opsional)" size="sm" />
                            </div>

                            {{-- Label Kondisional: Keperluan vs Catatan --}}
                            <flux:textarea
                                wire:model="form.note_necessity"
                                label="{{ $form->is_sick ? 'Catatan' : 'Keperluan' }}"
                                rows="3"
                                placeholder="{{ $form->is_sick ? 'Tuliskan catatan kondisi atau tindak lanjut santri...' : 'Tuliskan keperluan izin santri...' }}" />

                            @if ($form->regulation_status === RegulationStatus::DITOLAK()->value)
                                <flux:input wire:model="form.rejection_excuse" label="Alasan Penolakan" required size="sm" />
                            @endif

                            {{-- Data Pemohon --}}
                            <div class="rounded-2xl border border-slate-200 dark:border-zinc-700/80 bg-slate-50/60 dark:bg-zinc-800/40 p-3 space-y-2.5">
                                <p class="text-[11px] font-semibold text-slate-700 dark:text-zinc-200">Data Pemohon (Opsional)</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <flux:input wire:model="form.applicant_name" label="Nama Pemohon" size="sm" />
                                    <flux:input wire:model="form.applicant_family_status" label="Hubungan Keluarga"
                                        placeholder="Ayah / Wali" size="sm" />
                                    <flux:input wire:model="form.applicant_phone_number" label="No. HP Pemohon"
                                        placeholder="08xxxxxxxxxx" size="sm" />
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- FOOTER --}}
                    <div class="shrink-0 flex items-center justify-end gap-2
                                px-4 sm:px-5 py-2.5 border-t border-slate-200 dark:border-zinc-700
                                bg-slate-50/50 dark:bg-zinc-900/50">
                        <button type="button" @click="show = false"
                            class="px-4 py-1.5 text-[11px] font-medium rounded-full
                                   text-slate-700 dark:text-zinc-300 bg-white dark:bg-zinc-800
                                   border border-slate-300 dark:border-zinc-600
                                   hover:bg-slate-50 dark:hover:bg-zinc-700 transition-all duration-150">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save,load"
                            class="inline-flex items-center justify-center gap-1.5
                                   px-4 py-1.5 text-[11px] font-medium rounded-full text-white
                                   bg-sky-600/90 hover:bg-sky-600 disabled:opacity-60 disabled:cursor-wait
                                   transition-all duration-150">
                            <svg wire:loading wire:target="save" class="animate-spin size-3" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25" />
                                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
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