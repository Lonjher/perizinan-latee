<?php

namespace App\Console\Commands;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class EvaluateSantriPermissionsDueCommand extends Command
{
    protected $signature = 'permissions:evaluate-due
                            {--date= : Tanggal acuan evaluasi (format Y-m-d), default hari ini}
                            {--dry-run : Simulasi tanpa mengubah database}';

    protected $description = 'Aktivasi izin terjadwal, evaluasi is_due, sinkronisasi pelanggaran, dan nonaktifkan surat izin yang tidak berlaku';

    public function handle(): int
    {
        $referenceDate = $this->resolveReferenceDate();
        if ($referenceDate === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $cutoffDateString = $referenceDate->toDateString();

        $activatedCount = 0;
        $permissionsUpdated = 0;
        $extensionsUpdated = 0;
        $violationsUpserted = 0;
        $lettersDeactivated = 0;

        try {
            $activatedCount = $this->activateScheduledPermissions(
                $cutoffDateString,
                $dryRun
            );

            $permissionsUpdated = $this->evaluatePermissions(
                $referenceDate,
                $cutoffDateString,
                $dryRun,
                $violationsUpserted
            );

            $extensionsUpdated = $this->evaluateExtensions(
                $referenceDate,
                $cutoffDateString,
                $dryRun,
                $violationsUpserted
            );

            $lettersDeactivated = $this->deactivateInvalidPermissionLetters(
                $cutoffDateString,
                $dryRun
            );
        } catch (Throwable $exception) {
            $this->components->error('Evaluasi jatuh tempo gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Selesai (%s%s): izin diaktifkan=%d, permission diperbarui=%d, extension diperbarui=%d, pelanggaran disinkronkan=%d, surat dinonaktifkan=%d.',
            $cutoffDateString,
            $dryRun ? ', dry-run' : '',
            $activatedCount,
            $permissionsUpdated,
            $extensionsUpdated,
            $violationsUpserted,
            $lettersDeactivated
        ));

        return self::SUCCESS;
    }

    private function resolveReferenceDate(): ?CarbonInterface
    {
        $option = $this->option('date');
        if (! is_string($option) || $option === '') {
            return CarbonImmutable::now()->startOfDay();
        }

        $parsed = CarbonImmutable::createFromFormat('Y-m-d', $option);
        if ($parsed === null || $parsed->format('Y-m-d') !== $option) {
            $this->components->error('Format --date harus Y-m-d, contoh: 2026-12-18.');

            return null;
        }

        return $parsed->startOfDay();
    }

    /**
     * @return array<int, string>
     */
    private function terminalStatuses(): array
    {
        return [
            (string) RegulationStatus::DITOLAK()->value,
            (string) RegulationStatus::SELESAI()->value,
        ];
    }

    private function activateScheduledPermissions(
        string $cutoffDateString,
        bool $dryRun
    ): int {
        $query = SantriPermission::query()
            ->where('regulation_status', RegulationStatus::DIJADWALKAN()->value)
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->whereNotNull('start_date')
            ->whereDate('start_date', '<=', $cutoffDateString);

        if ($dryRun) {
            return $query->count();
        }

        return $query->update([
            'regulation_status' => RegulationStatus::AKTIF()->value,
        ]);
    }

    private function evaluatePermissions(
        CarbonInterface $referenceDate,
        string $cutoffDateString,
        bool $dryRun,
        int &$violationsUpserted
    ): int {
        $updatedCount = 0;
        SantriPermission::query()
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->whereIn('regulation_status', [
                RegulationStatus::AKTIF()->value,
                RegulationStatus::KADALUARSA()->value,
            ])
            ->whereDoesntHave('extensions')
            ->where(function ($query) use ($cutoffDateString): void {
                $query->where(function ($sub) use ($cutoffDateString): void {
                    $sub->whereNotNull('effective_end_date')
                        ->whereDate('effective_end_date', '<', $cutoffDateString);
                })->orWhere(function ($sub) use ($cutoffDateString): void {
                    $sub->whereNull('effective_end_date')
                        ->whereNotNull('last_date')
                        ->whereDate('last_date', '<', $cutoffDateString);
                });
            })
            ->orderBy('id')
            ->chunkById(200, function (Collection $permissions) use ($referenceDate, $dryRun, &$updatedCount, &$violationsUpserted): void {
                foreach ($permissions as $permission) {
                    /** @var SantriPermission $permission */
                    $deadline = $permission->effective_end_date ?? $permission->last_date;
                    if ($deadline === null) {
                        continue;
                    }

                    $deadlineDay = $deadline->copy()->startOfDay();
                    $dayCount = max(1, (int) $deadlineDay->diffInDays($referenceDate, false));

                    $violationType = $permission->is_home
                        ? ViolationType::LAMBAT_KEMBALI()
                        : ViolationType::LAMBAT_VERIFIKASI();

                    if ($dryRun) {
                        if (
                            ! $permission->is_due
                            || ! $permission->regulation_status->equals(RegulationStatus::KADALUARSA())
                        ) {
                            $updatedCount++;
                        }
                        $violationsUpserted++;

                        continue;
                    }

                    DB::transaction(function () use ($permission, $violationType, $dayCount, &$updatedCount, &$violationsUpserted): void {
                        if (
                            ! $permission->is_due
                            || ! $permission->regulation_status->equals(RegulationStatus::KADALUARSA())
                        ) {
                            $permission->update([
                                'is_due' => true,
                                'regulation_status' => RegulationStatus::KADALUARSA(),
                            ]);
                            $updatedCount++;
                        }

                        if ($this->syncViolation(
                            santriPermissionId: (int) $permission->getKey(),
                            santriId: (int) $permission->santri_id,
                            permissionExtensionId: null,
                            violationType: $violationType,
                            dayCount: $dayCount
                        )) {
                            $violationsUpserted++;
                        }
                    });
                }
            });

        return $updatedCount;
    }

    private function evaluateExtensions(
        CarbonInterface $referenceDate,
        string $cutoffDateString,
        bool $dryRun,
        int &$violationsUpserted
    ): int {
        $updatedCount = 0;
        PermissionExtension::query()
            ->with('permission')
            ->whereDate('last_new_permission_date', '<', $cutoffDateString)
            ->whereHas('permission', function ($query): void {
                $query->where('permission_status', false)
                    ->whereNull('actual_finished_date')
                    ->whereIn('regulation_status', [
                        RegulationStatus::AKTIF()->value,
                        RegulationStatus::KADALUARSA()->value,
                    ]);
            })
            ->whereRaw('permission_extensions.renewal_cycle = (
                SELECT MAX(pe2.renewal_cycle)
                FROM permission_extensions pe2
                WHERE pe2.santri_permission_id = permission_extensions.santri_permission_id
                  AND pe2.deleted_at IS NULL
            )')
            ->orderBy('id')
            ->chunkById(200, function (Collection $extensions) use ($referenceDate, $dryRun, &$updatedCount, &$violationsUpserted): void {
                foreach ($extensions as $extension) {
                    /** @var PermissionExtension $extension */
                    $permission = $extension->permission;
                    if (! $permission instanceof SantriPermission || $extension->last_new_permission_date === null) {
                        continue;
                    }

                    $deadline = $extension->last_new_permission_date->copy()->startOfDay();
                    $dayCount = max(1, (int) $deadline->diffInDays($referenceDate, false));

                    if ($dryRun) {
                        if (
                            ! $extension->is_due
                            || ! $permission->is_due
                            || ! $permission->regulation_status->equals(RegulationStatus::KADALUARSA())
                        ) {
                            $updatedCount++;
                        }
                        $violationsUpserted++;

                        continue;
                    }

                    DB::transaction(function () use ($extension, $permission, $dayCount, &$updatedCount, &$violationsUpserted): void {
                        $changed = false;

                        if (! $extension->is_due) {
                            $extension->update(['is_due' => true]);
                            $changed = true;
                        }

                        if (
                            ! $permission->is_due
                            || ! $permission->regulation_status->equals(RegulationStatus::KADALUARSA())
                        ) {
                            $permission->update([
                                'is_due' => true,
                                'regulation_status' => RegulationStatus::KADALUARSA(),
                            ]);
                            $changed = true;
                        }

                        if ($changed) {
                            $updatedCount++;
                        }

                        if ($this->syncViolation(
                            santriPermissionId: (int) $extension->santri_permission_id,
                            santriId: (int) $permission->santri_id,
                            permissionExtensionId: (int) $extension->getKey(),
                            violationType: ViolationType::LAMBAT_PERPANJANG(),
                            dayCount: $dayCount
                        )) {
                            $violationsUpserted++;
                        }
                    });
                }
            });

        return $updatedCount;
    }

    /**
     * Menonaktifkan surat izin aktif milik perizinan yang sudah selesai, terhapus,
     * berstatus terminal, jatuh tempo, atau melewati batas akhir efektif.
     */
    private function deactivateInvalidPermissionLetters(
        string $cutoffDateString,
        bool $dryRun
    ): int {
        $terminalStatuses = $this->terminalStatuses();

        $query = PermissionLetter::query()
            ->where('status', true)
            ->where(function ($outer) use ($terminalStatuses, $cutoffDateString): void {
                $outer->whereDoesntHave('permission')
                    ->orWhereHas('permission', function ($permission) use ($terminalStatuses, $cutoffDateString): void {
                        // Dibungkus nested where agar kondisi OR tetap terkurung di dalam EXISTS
                        $permission->where(function ($cond) use ($terminalStatuses, $cutoffDateString): void {
                            $cond->where('permission_status', true)
                                ->orWhereNotNull('actual_finished_date')
                                ->orWhereIn('regulation_status', $terminalStatuses)
                                ->orWhere('regulation_status', RegulationStatus::KADALUARSA()->value)
                                ->orWhere('is_due', true)
                                ->orWhere(function ($sub) use ($cutoffDateString): void {
                                    $sub->whereNotNull('effective_end_date')
                                        ->whereDate('effective_end_date', '<', $cutoffDateString);
                                })
                                ->orWhere(function ($sub) use ($cutoffDateString): void {
                                    $sub->whereNull('effective_end_date')
                                        ->whereNotNull('last_date')
                                        ->whereDate('last_date', '<', $cutoffDateString);
                                });
                        });
                    });
            });

        if ($dryRun) {
            return $query->count();
        }

        return $query->update([
            'status' => false,
        ]);
    }

    private function syncViolation(
        int $santriPermissionId,
        int $santriId,
        ?int $permissionExtensionId,
        ViolationType $violationType,
        int $dayCount
    ): bool {
        $existing = SantriViolation::query()
            ->where('santri_permission_id', $santriPermissionId)
            ->where('violation_type', $violationType->value)
            ->when(
                $permissionExtensionId !== null,
                fn ($query) => $query->where('permission_extension_id', $permissionExtensionId),
                fn ($query) => $query->whereNull('permission_extension_id')
            )
            ->lockForUpdate()
            ->first();

        if ($existing instanceof SantriViolation) {
            if ($existing->is_verified) {
                return false;
            }

            $newDayCount = max((int) ($existing->day_count ?? 0), $dayCount);
            if ($newDayCount === (int) ($existing->day_count ?? 0)) {
                return false;
            }

            $existing->update([
                'day_count' => $newDayCount,
            ]);

            return true;
        }

        SantriViolation::create([
            'santri_permission_id' => $santriPermissionId,
            'santri_id' => $santriId,
            'permission_extension_id' => $permissionExtensionId,
            'violation_type' => $violationType,
            'day_count' => $dayCount,
            'is_verified' => false,
        ]);

        return true;
    }
}
