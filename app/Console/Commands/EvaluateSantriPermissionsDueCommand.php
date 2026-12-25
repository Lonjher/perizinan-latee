<?php

namespace App\Console\Commands;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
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

    protected $description = 'Aktivasi izin terjadwal, evaluasi is_due, dan hitung/sinkronisasi pelanggaran pada santri_permissions serta permission_extensions';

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
        } catch (Throwable $exception) {
            $this->components->error('Evaluasi jatuh tempo gagal: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Selesai (%s%s): izin diaktifkan=%d, permission diperbarui=%d, extension diperbarui=%d, pelanggaran disinkronkan=%d.',
            $cutoffDateString,
            $dryRun ? ', dry-run' : '',
            $activatedCount,
            $permissionsUpdated,
            $extensionsUpdated,
            $violationsUpserted
        ));

        return self::SUCCESS;
    }

    private function resolveReferenceDate(): ?CarbonInterface
    {
        $option = $this->option('date');
        if (!is_string($option) || $option === '') {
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
            (string) RegulationStatus::KADALUARSA()->value,
        ];
    }

    private function activateScheduledPermissions(
        string $cutoffDateString,
        bool $dryRun
    ): int {
        $query = SantriPermission::query()
            ->where('regulation_status', RegulationStatus::DIJADWALKAN()->value)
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
        $terminalStatuses = $this->terminalStatuses();

        SantriPermission::query()
            ->whereNull('actual_finished_date')
            ->whereNotIn('regulation_status', $terminalStatuses)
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
                        $updatedCount++;
                        $violationsUpserted++;

                        continue;
                    }

                    DB::transaction(function () use ($permission, $violationType, $dayCount, &$updatedCount, &$violationsUpserted): void {
                        $permission->update([
                            'is_due' => true,
                        ]);
                        $updatedCount++;

                        $this->syncViolation(
                            santriPermissionId: (int) $permission->getKey(),
                            santriId: (int) $permission->santri_id,
                            permissionExtensionId: null,
                            violationType: $violationType,
                            dayCount: $dayCount
                        );
                        $violationsUpserted++;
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
        $terminalStatuses = $this->terminalStatuses();

        PermissionExtension::query()
            ->with('permission')
            ->whereDate('last_new_permission_date', '<', $cutoffDateString)
            ->whereHas('permission', function ($query) use ($terminalStatuses): void {
                $query->whereNull('actual_finished_date')
                    ->whereNotIn('regulation_status', $terminalStatuses);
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
                    if (!$permission instanceof SantriPermission) {
                        continue;
                    }

                    $deadline = $extension->last_new_permission_date->copy()->startOfDay();
                    $dayCount = max(1, (int) $deadline->diffInDays($referenceDate, false));

                    if ($dryRun) {
                        $updatedCount++;
                        $violationsUpserted++;

                        continue;
                    }

                    DB::transaction(function () use ($extension, $permission, $dayCount, &$updatedCount, &$violationsUpserted): void {
                        $extension->update([
                            'is_due' => true,
                        ]);
                        $permission->update([
                            'is_due' => true,
                        ]);
                        $updatedCount++;

                        $this->syncViolation(
                            santriPermissionId: (int) $extension->santri_permission_id,
                            santriId: (int) $permission->santri_id,
                            permissionExtensionId: (int) $extension->getKey(),
                            violationType: ViolationType::LAMBAT_PERPANJANG(),
                            dayCount: $dayCount
                        );
                        $violationsUpserted++;
                    });
                }
            });

        return $updatedCount;
    }

    private function syncViolation(
        int $santriPermissionId,
        int $santriId,
        ?int $permissionExtensionId,
        ViolationType $violationType,
        int $dayCount
    ): void {
        $existing = SantriViolation::query()
            ->where('santri_permission_id', $santriPermissionId)
            ->where('violation_type', $violationType->value)
            ->when(
                $permissionExtensionId !== null,
                fn($query) => $query->where('permission_extension_id', $permissionExtensionId),
                fn($query) => $query->whereNull('permission_extension_id')
            )
            ->first();

        if ($existing instanceof SantriViolation) {
            if ($existing->is_verified) {
                return;
            }

            $existing->update([
                'day_count' => max((int) ($existing->day_count ?? 0), $dayCount),
            ]);

            return;
        }

        SantriViolation::create([
            'santri_permission_id' => $santriPermissionId,
            'santri_id' => $santriId,
            'permission_extension_id' => $permissionExtensionId,
            'violation_type' => $violationType,
            'day_count' => $dayCount,
            'is_verified' => false,
        ]);
    }
}