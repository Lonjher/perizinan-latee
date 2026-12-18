<?php

namespace App\Services;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SantriPermissionService
{
    /**
     * Membuat perizinan santri baru dan menyinkronkan batas akhir aktif + anamnesa (jika sakit).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array{anamnesia_id: int, notes?: string|null}>  $anamnesias
     */
    public function createPermission(array $data, array $anamnesias = []): SantriPermission
    {
        return DB::transaction(function () use ($data, $anamnesias): SantriPermission {
            $isSick = (bool) ($data['is_sick'] ?? false);
            $lastDate = isset($data['last_date']) && $data['last_date'] !== ''
                ? Carbon::parse($data['last_date'])->startOfDay()
                : null;

            $regulationStatus = $data['regulation_status'] instanceof RegulationStatus
                ? $data['regulation_status']
                : RegulationStatus::from((string) ($data['regulation_status'] ?? RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value));

            $tpToPDate = isset($data['tp_to_p_date']) && $data['tp_to_p_date'] !== ''
                ? Carbon::parse((string) $data['tp_to_p_date'])->startOfDay()
                : null;

            $permission = SantriPermission::create([
                'santri_id' => $data['santri_id'],
                'is_sick' => $isSick,
                'is_home' => (bool) ($data['is_home'] ?? false),
                'service_type_id' => $isSick ? ($data['service_type_id'] ?? null) : null,
                'santri_permission_type_id' => $data['santri_permission_type_id'] ?? null,
                'note_necessity' => $data['note_necessity'] ?? null,
                'start_date' => Carbon::parse($data['start_date'])->startOfDay(),
                'last_date' => $lastDate,
                'effective_end_date' => $lastDate,
                'tp_to_p_date' => $tpToPDate,
                'applicant_name' => $data['applicant_name'] ?? null,
                'applicant_family_status' => $data['applicant_family_status'] ?? null,
                'applicant_phone_number' => $data['applicant_phone_number'] ?? null,
                'is_due' => false,
                'regulation_status' => $regulationStatus,
                'permission_status' => false,
                'rejection_excuse' => $data['rejection_excuse'] ?? null,
                'actual_finished_date' => null,
            ]);

            if ($isSick && ! empty($anamnesias)) {
                $syncData = [];
                foreach ($anamnesias as $item) {
                    $syncData[(int) $item['anamnesia_id']] = [
                        'notes' => $item['notes'] ?? null,
                    ];
                }
                $permission->anamnesias()->sync($syncData);
            }

            return $permission->fresh(['anamnesias', 'serviceType', 'permissionType']) ?? $permission;
        });
    }

    /**
     * Menambahkan siklus perpanjangan perizinan, memperbarui batas aktif,
     * dan mencatat pelanggaran `lambat_perpanjang` jika diajukan melewati batas sebelumnya.
     *
     * @param  array<string, mixed>  $data
     */
    public function extendPermission(
        SantriPermission $permission,
        array $data,
        ?CarbonInterface $submittedAt = null
    ): PermissionExtension {
        return DB::transaction(function () use ($permission, $data, $submittedAt): PermissionExtension {
            /** @var SantriPermission $lockedPermission */
            $lockedPermission = SantriPermission::query()
                ->whereKey($permission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPermission->regulation_status->isTerminal()) {
                throw new InvalidArgumentException('Perizinan dengan status terminal tidak dapat diperpanjang.');
            }

            if ($lockedPermission->actual_finished_date !== null) {
                throw new InvalidArgumentException('Perizinan yang sudah selesai tidak dapat diperpanjang.');
            }

            $previousDeadline = $lockedPermission->effective_end_date ?? $lockedPermission->last_date;
            if ($previousDeadline === null) {
                throw new InvalidArgumentException('Perizinan tidak memiliki tanggal batas akhir sebelumnya untuk diperpanjang.');
            }

            $newDeadline = Carbon::parse($data['last_new_permission_date'])->startOfDay();
            $submittedDate = Carbon::parse($submittedAt ?? ($data['submitted_at'] ?? now()))->startOfDay();

            $nextCycle = ((int) PermissionExtension::query()
                ->withTrashed()
                ->where('santri_permission_id', $lockedPermission->getKey())
                ->max('renewal_cycle')) + 1;

            $extension = PermissionExtension::create([
                'santri_permission_id' => $lockedPermission->getKey(),
                'last_previous_permission_date' => $previousDeadline,
                'last_new_permission_date' => $newDeadline,
                'applicant_name' => $data['applicant_name'] ?? $lockedPermission->applicant_name,
                'reason' => $data['reason'] ?? null,
                'submission_method' => $data['submission_method'],
                'attachment' => $data['attachment'] ?? null,
                'is_due' => false,
                'renewal_cycle' => $nextCycle,
            ]);

            $lockedPermission->update([
                'effective_end_date' => $newDeadline,
                'is_due' => false,
                'regulation_status' => RegulationStatus::AKTIF(),
            ]);

            $lateDays = $this->calculateLateDays($previousDeadline, $submittedDate);
            if ($lateDays > 0) {
                SantriViolation::create([
                    'santri_permission_id' => $lockedPermission->getKey(),
                    'santri_id' => $lockedPermission->santri_id,
                    'permission_extension_id' => $extension->getKey(),
                    'violation_type' => ViolationType::LAMBAT_PERPANJANG(),
                    'day_count' => $lateDays,
                    'is_verified' => false,
                ]);
            }

            return $extension;
        });
    }

    /**
     * Menyelesaikan perizinan (`actual_finished_date` + `permission_status = true`)
     * dan mencatat/memperbarui `lambat_kembali` atau `lambat_verifikasi` jika melewati batas efektif.
     */
    public function finishPermission(
        SantriPermission $permission,
        CarbonInterface|string $actualFinishedDate,
        ?RegulationStatus $regulationStatus = null,
        ?bool $isExemption = null,
        ?string $exemptionExcuse = null
    ): SantriPermission {
        return DB::transaction(function () use (
            $permission,
            $actualFinishedDate,
            $regulationStatus,
            $isExemption,
            $exemptionExcuse
        ): SantriPermission {
            /** @var SantriPermission $lockedPermission */
            $lockedPermission = SantriPermission::query()
                ->whereKey($permission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $finishedDate = Carbon::parse($actualFinishedDate)->startOfDay();
            $deadline = $lockedPermission->effective_end_date ?? $lockedPermission->last_date;

            $updatePayload = [
                'actual_finished_date' => $finishedDate,
                'permission_status' => true,
                'is_due' => false,
            ];

            if ($regulationStatus !== null) {
                $updatePayload['regulation_status'] = $regulationStatus;
            }

            $lockedPermission->update($updatePayload);

            if ($deadline !== null) {
                $lateDays = $this->calculateLateDays($deadline, $finishedDate);

                if ($lateDays > 0) {
                    $violationType = $lockedPermission->is_home
                        ? ViolationType::LAMBAT_KEMBALI()
                        : ViolationType::LAMBAT_VERIFIKASI();

                    $existing = SantriViolation::query()
                        ->where('santri_permission_id', $lockedPermission->getKey())
                        ->whereNull('permission_extension_id')
                        ->where('violation_type', $violationType->value)
                        ->first();

                    $exemptionPayload = [];
                    if ($isExemption !== null || $exemptionExcuse !== null) {
                        $exemptionPayload = [
                            'is_exemption' => $isExemption,
                            'exemption_excuse' => $exemptionExcuse,
                        ];
                    }

                    if ($existing instanceof SantriViolation) {
                        $existing->update([
                            'day_count' => max((int) ($existing->day_count ?? 0), $lateDays),
                            ...$exemptionPayload,
                        ]);
                    } else {
                        SantriViolation::create([
                            'santri_permission_id' => $lockedPermission->getKey(),
                            'santri_id' => $lockedPermission->santri_id,
                            'permission_extension_id' => null,
                            'violation_type' => $violationType,
                            'day_count' => $lateDays,
                            'is_verified' => false,
                            ...$exemptionPayload,
                        ]);
                    }
                }
            }

            return $lockedPermission->fresh(['violations']) ?? $lockedPermission;
        });
    }

    /**
     * Menghitung selisih hari keterlambatan (>= 0) antara batas akhir dan tanggal aktual.
     */
    public function calculateLateDays(CarbonInterface $deadline, CarbonInterface $actualDate): int
    {
        $start = Carbon::parse($deadline)->startOfDay();
        $end = Carbon::parse($actualDate)->startOfDay();

        if ($end->lessThanOrEqualTo($start)) {
            return 0;
        }

        return max(0, (int) $start->diffInDays($end, false));
    }
}
