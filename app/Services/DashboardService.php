<?php

namespace App\Services;

use App\Models\SantriPermission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardService
{
    /**
     * Warna konsisten lintas grafik (selaras dengan palet Tailwind aplikasi).
     *
     * @var array<int, string>
     */
    private const PALETTE = [
        '#0284c7', // sky-600
        '#059669', // emerald-600
        '#f59e0b', // amber-500
        '#e11d48', // rose-600
        '#4f46e5', // indigo-600
        '#0d9488', // teal-600
        '#ea580c', // orange-600
        '#64748b', // slate-500
    ];

    /**
     * Menentukan batas tanggal & granularitas bucket grafik.
     *
     * @return array{from: ?CarbonImmutable, to: ?CarbonImmutable, chart_from: CarbonImmutable, chart_to: CarbonImmutable, granularity: string, label: string}
     */
    public function resolvePeriod(string $preset, ?string $startDate = null, ?string $endDate = null): array
    {
        $today = CarbonImmutable::today();

        [$from, $to, $label] = match ($preset) {
            '7d' => [$today->subDays(6), $today, '7 Hari Terakhir'],
            '30d' => [$today->subDays(29), $today, '30 Hari Terakhir'],
            '90d' => [$today->subDays(89), $today, '90 Hari Terakhir'],
            'month' => [$today->startOfMonth(), $today->endOfMonth(), $today->translatedFormat('F Y')],
            'year' => [$today->startOfYear(), $today->endOfYear(), 'Tahun '.$today->year],
            'all' => [null, null, 'Semua Waktu'],
            'custom' => $this->resolveCustomBounds($startDate, $endDate, $today),
            default => [$today->subDays(29), $today, '30 Hari Terakhir'],
        };

        $chartFrom = $from ?? $today->subMonths(11)->startOfMonth();
        $chartTo = $to ?? $today->endOfMonth();

        $days = (int) $chartFrom->diffInDays($chartTo) + 1;
        $granularity = match (true) {
            $days <= 35 => 'day',
            $days <= 120 => 'week',
            default => 'month',
        };

        return [
            'from' => $from,
            'to' => $to,
            'chart_from' => $chartFrom,
            'chart_to' => $chartTo,
            'granularity' => $granularity,
            'label' => $label,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private function resolveCustomBounds(?string $startDate, ?string $endDate, CarbonImmutable $today): array
    {
        try {
            $from = $startDate ? CarbonImmutable::parse($startDate)->startOfDay() : $today->subDays(29);
        } catch (\Throwable) {
            $from = $today->subDays(29);
        }

        try {
            $to = $endDate ? CarbonImmutable::parse($endDate)->startOfDay() : $today;
        } catch (\Throwable) {
            $to = $today;
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, $from->format('d/m/Y').' – '.$to->format('d/m/Y')];
    }

    /**
     * Membangun daftar key & label bucket waktu yang berurutan agar grafik tidak berlubang.
     *
     * @return array{keys: array<int, string>, labels: array<int, string>}
     */
    public function buildBuckets(CarbonImmutable $from, CarbonImmutable $to, string $granularity): array
    {
        $keys = [];
        $labels = [];

        if ($granularity === 'day') {
            $cursor = $from->startOfDay();
            while ($cursor->lessThanOrEqualTo($to)) {
                $keys[] = $cursor->toDateString();
                $labels[] = $cursor->format('d/m');
                $cursor = $cursor->addDay();
            }
        } elseif ($granularity === 'week') {
            $cursor = $from->startOfWeek(CarbonImmutable::MONDAY);
            while ($cursor->lessThanOrEqualTo($to)) {
                $keys[] = $cursor->toDateString();
                $labels[] = 'Mgg '.$cursor->format('d/m');
                $cursor = $cursor->addWeek();
            }
        } else {
            $cursor = $from->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $keys[] = $cursor->format('Y-m');
                $labels[] = $cursor->translatedFormat('M Y');
                $cursor = $cursor->addMonth();
            }
        }

        return ['keys' => $keys, 'labels' => $labels];
    }

    /**
     * Ekspresi SQL MySQL untuk mengelompokkan tanggal ke key bucket yang cocok dengan buildBuckets().
     */
    private function bucketSql(string $column, string $granularity): string
    {
        if (DB::getDriverName() === 'sqlite') {
            return match ($granularity) {
                'day' => "strftime('%Y-%m-%d', {$column})",
                'week' => "strftime('%Y-%m-%d', date({$column}, '-' || ((strftime('%w', {$column}) + 6) % 7) || ' days'))",
                default => "strftime('%Y-%m', {$column})",
            };
        }
        if (DB::getDriverName() === 'sqlite') {
            return match ($granularity) {
                'day' => "strftime('%Y-%m-%d', {$column})",
                'week' => "strftime('%Y-%m-%d', date({$column}, '-' || ((strftime('%w', {$column}) + 6) % 7) || ' days'))",
                default => "strftime('%Y-%m', {$column})",
            };
        }

        return match ($granularity) {
            'day' => "DATE_FORMAT({$column}, '%Y-%m-%d')",
            'week' => "DATE_FORMAT(DATE_SUB(DATE({$column}), INTERVAL WEEKDAY({$column}) DAY), '%Y-%m-%d')",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    /**
     * Metadata tampilan untuk nilai regulation_status.
     *
     * @return array{label: string, color: string, hex: string}
     */
    public function statusMeta(?string $status): array
    {
        $key = strtolower(trim((string) $status));

        return match ($key) {
            'dijadwalkan' => ['label' => 'Dijadwalkan', 'color' => 'indigo', 'hex' => '#4f46e5'],
            'menunggu_verifikasi_kamtib' => ['label' => 'Menunggu Verifikasi', 'color' => 'amber', 'hex' => '#f59e0b'],
            'aktif' => ['label' => 'Aktif', 'color' => 'emerald', 'hex' => '#059669'],
            'selesai' => ['label' => 'Selesai', 'color' => 'sky', 'hex' => '#0284c7'],
            'ditolak' => ['label' => 'Ditolak', 'color' => 'rose', 'hex' => '#e11d48'],
            'kadaluarsa' => ['label' => 'Kadaluarsa', 'color' => 'orange', 'hex' => '#ea580c'],
            default => ['label' => $key !== '' ? Str::headline($key) : 'Tidak Diketahui', 'color' => 'zinc', 'hex' => '#64748b'],
        };
    }

    /**
     * Metadata tampilan untuk tipe pelanggaran.
     *
     * @return array{label: string, color: string, hex: string}
     */
    public function violationMeta(?string $type): array
    {
        $key = strtolower(trim((string) $type));

        return match ($key) {
            'lambat_kembali' => ['label' => 'Lambat Kembali', 'color' => 'rose', 'hex' => '#e11d48'],
            'lambat_perpanjang' => ['label' => 'Lambat Perpanjang', 'color' => 'amber', 'hex' => '#f59e0b'],
            'lambat_verifikasi' => ['label' => 'Lambat Verifikasi', 'color' => 'orange', 'hex' => '#ea580c'],
            default => ['label' => $key !== '' ? Str::headline($key) : 'Lainnya', 'color' => 'zinc', 'hex' => '#64748b'],
        };
    }

    /**
     * @return array<int, object>
     */
    public function areaOptions(): array
    {
        return DB::table('areas')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->all();
    }

    /**
     * @return array<int, object>
     */
    public function serviceTypeOptions(): array
    {
        return DB::table('service_types')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->all();
    }

    /**
     * @return array<int, object>
     */
    public function institutionOptions(): array
    {
        return DB::table('formal_institutions')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->all();
    }

    /**
     * Menghitung distribusi status perizinan tanpa join pivot agar tidak terjadi duplikasi baris.
     *
     * @return array<int, array{status: string, label: string, color: string, hex: string, count: int}>
     */
    private function permissionStatusBreakdown(array $period, ?bool $isSick = null, ?int $areaId = null, ?int $serviceTypeId = null): array
    {
        $rows = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($isSick !== null, fn ($q) => $q->where('sp.is_sick', $isSick))
            ->when($period['from'] && $period['to'], fn ($q) => $q->whereBetween('sp.start_date', [
                $period['from']->toDateString(),
                $period['to']->toDateString(),
            ]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($serviceTypeId, fn ($q) => $q->where('sp.service_type_id', $serviceTypeId))
            ->selectRaw('sp.regulation_status as status, COUNT(sp.id) as total')
            ->groupBy('sp.regulation_status')
            ->orderByDesc('total')
            ->get();

        return $rows->map(function ($row): array {
            $meta = $this->statusMeta($row->status);

            return [
                'status' => (string) $row->status,
                'label' => $meta['label'],
                'color' => $meta['color'],
                'hex' => $meta['hex'],
                'count' => (int) $row->total,
            ];
        })->all();
    }

    // ════════════════════════════════════════════════════════════════
    // 1. ADMIN — LAPORAN SEMUANYA
    // ════════════════════════════════════════════════════════════════

    /**
     * @return array<string, mixed>
     */
    public function adminSummary(array $period): array
    {
        $from = $period['from'];
        $to = $period['to'];
        $chartFrom = $period['chart_from'];
        $chartTo = $period['chart_to'];
        $granularity = $period['granularity'];
        $buckets = $this->buildBuckets($chartFrom, $chartTo, $granularity);

        // Ringkasan Master Data (semua waktu)
        $master = [
            'total_santris' => DB::table('santris')->whereNull('deleted_at')->count(),
            'active_santris' => DB::table('santris')->whereNull('deleted_at')->where('status', true)->count(),
            'total_areas' => DB::table('areas')->whereNull('deleted_at')->count(),
            'total_institutions' => DB::table('formal_institutions')->whereNull('deleted_at')->count(),
            'total_classes' => DB::table('formal_institution_classes')->whereNull('deleted_at')->count(),
            'active_users' => DB::table('users')->where('is_active', true)->count(),
        ];

        // KPI Lintas Divisi (mengikuti filter periode)
        $permStats = DB::table('santri_permissions as sp')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->whereNull('sp.deleted_at')
            ->selectRaw('COUNT(sp.id) as total')
            ->selectRaw('SUM(CASE WHEN sp.is_sick = 1 THEN 1 ELSE 0 END) as sick_total')
            ->selectRaw('SUM(CASE WHEN sp.is_sick = 0 THEN 1 ELSE 0 END) as non_sick_total')
            ->selectRaw("SUM(CASE WHEN sp.permission_status = 0 AND (sp.is_due = 1 OR sp.regulation_status = 'kadaluarsa') THEN 1 ELSE 0 END) as due_active")
            ->selectRaw('COUNT(DISTINCT CASE WHEN sp.is_sick = 1 THEN sp.santri_id END) as unique_sick_santris')
            ->first();

        $pendingVerificationCount = DB::table('santri_permissions')
            ->where('regulation_status', 'menunggu_verifikasi_kamtib')
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->whereNull('deleted_at')
            ->count();

        $violationStats = DB::table('santri_violations as v')
            ->when($from && $to, fn ($q) => $q->whereBetween('v.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->whereNull('v.deleted_at')
            ->selectRaw('COUNT(v.id) as total')
            ->selectRaw('SUM(CASE WHEN v.is_verified = 0 THEN 1 ELSE 0 END) as unverified')
            ->selectRaw('SUM(CASE WHEN v.is_exemption = 1 THEN 1 ELSE 0 END) as exempted')
            ->first();

        $extensionCount = DB::table('permission_extensions')
            ->when($from && $to, fn ($q) => $q->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->whereNull('deleted_at')
            ->count();

        $letterStats = DB::table('permission_letters')
            ->when($from && $to, fn ($q) => $q->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->whereNull('deleted_at')
            ->selectRaw('COUNT(id) as total_letters')
            ->selectRaw('SUM(CASE WHEN print_count > 0 THEN 1 ELSE 0 END) as printed_unique')
            ->selectRaw('COALESCE(SUM(print_count), 0) as total_prints')
            ->first();

        // Tren Gabungan per Bucket Waktu
        $permBucketSql = $this->bucketSql('start_date', $granularity);
        $permTrend = DB::table('santri_permissions')
            ->whereBetween('start_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
            ->whereNull('deleted_at')
            ->selectRaw("{$permBucketSql} as bucket")
            ->selectRaw('SUM(CASE WHEN is_sick = 1 THEN 1 ELSE 0 END) as sick')
            ->selectRaw('SUM(CASE WHEN is_sick = 0 THEN 1 ELSE 0 END) as necessity')
            ->groupByRaw($permBucketSql)
            ->get()
            ->keyBy('bucket');

        $vioBucketSql = $this->bucketSql('created_at', $granularity);
        $vioTrend = DB::table('santri_violations')
            ->whereBetween('created_at', [$chartFrom->startOfDay(), $chartTo->endOfDay()])
            ->whereNull('deleted_at')
            ->selectRaw("{$vioBucketSql} as bucket, COUNT(id) as total")
            ->groupByRaw($vioBucketSql)
            ->pluck('total', 'bucket');

        $extBucketSql = $this->bucketSql('created_at', $granularity);
        $extTrend = DB::table('permission_extensions')
            ->whereBetween('created_at', [$chartFrom->startOfDay(), $chartTo->endOfDay()])
            ->whereNull('deleted_at')
            ->selectRaw("{$extBucketSql} as bucket, COUNT(id) as total")
            ->groupByRaw($extBucketSql)
            ->pluck('total', 'bucket');

        $statusBreakdown = $this->permissionStatusBreakdown($period);

        return [
            'master' => $master,
            'kpi' => [
                'total_permissions' => (int) ($permStats->total ?? 0),
                'sick_total' => (int) ($permStats->sick_total ?? 0),
                'non_sick_total' => (int) ($permStats->non_sick_total ?? 0),
                'unique_sick_santris' => (int) ($permStats->unique_sick_santris ?? 0),
                'due_active' => (int) ($permStats->due_active ?? 0),
                'pending_verification' => $pendingVerificationCount,
                'total_violations' => (int) ($violationStats->total ?? 0),
                'unverified_violations' => (int) ($violationStats->unverified ?? 0),
                'exempted_violations' => (int) ($violationStats->exempted ?? 0),
                'total_extensions' => $extensionCount,
                'total_letters' => (int) ($letterStats->total_letters ?? 0),
                'printed_unique' => (int) ($letterStats->printed_unique ?? 0),
                'total_prints' => (int) ($letterStats->total_prints ?? 0),
            ],
            'status_breakdown' => $statusBreakdown,
            'combined_chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [
                    [
                        'label' => 'Izin Sakit',
                        'data' => array_map(fn ($k) => (int) ($permTrend->get($k)?->sick ?? 0), $buckets['keys']),
                        'borderColor' => '#059669',
                        'backgroundColor' => 'rgba(5, 150, 105, 0.12)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                    [
                        'label' => 'Izin Keperluan',
                        'data' => array_map(fn ($k) => (int) ($permTrend->get($k)?->necessity ?? 0), $buckets['keys']),
                        'borderColor' => '#0284c7',
                        'backgroundColor' => 'rgba(2, 132, 199, 0.08)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                    [
                        'label' => 'Pelanggaran',
                        'data' => array_map(fn ($k) => (int) ($vioTrend->get($k) ?? 0), $buckets['keys']),
                        'borderColor' => '#e11d48',
                        'backgroundColor' => '#e11d48',
                        'tension' => 0.35,
                        'fill' => false,
                    ],
                    [
                        'label' => 'Perpanjangan',
                        'data' => array_map(fn ($k) => (int) ($extTrend->get($k) ?? 0), $buckets['keys']),
                        'borderColor' => '#f59e0b',
                        'backgroundColor' => '#f59e0b',
                        'tension' => 0.35,
                        'fill' => false,
                    ],
                ],
            ],
            'status_chart' => [
                'type' => 'doughnut',
                'labels' => array_column($statusBreakdown, 'label'),
                'datasets' => [[
                    'data' => array_column($statusBreakdown, 'count'),
                    'backgroundColor' => array_column($statusBreakdown, 'hex'),
                    'borderWidth' => 0,
                ]],
            ],
            'top_anamnesias' => $this->topAnamnesias($period),
            'top_areas_violation' => $this->topAreasByViolation($period),
            'top_institutions' => $this->topInstitutions($period),
        ];
    }

    /**
     * @return array<int, array{id: int, name: string, unique_santris: int, total_cases: int}>
     */
    private function topAnamnesias(array $period): array
    {
        $firstCases = DB::table('permission_anamnesias as pa')
            ->join('santri_permissions as sp', 'sp.id', '=', 'pa.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->where('sp.is_sick', true)
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when(
                $period['from'] && $period['to'],
                fn ($query) => $query->whereBetween('sp.start_date', [
                    $period['from']->toDateString(),
                    $period['to']->toDateString(),
                ])
            )
            ->selectRaw('pa.anamnesia_id, sp.santri_id, COUNT(sp.id) as cases_count')
            ->groupBy('pa.anamnesia_id', 'sp.santri_id');

        return DB::query()
            ->fromSub($firstCases, 'fp')
            ->join('anamnesias as an', 'an.id', '=', 'fp.anamnesia_id')
            ->whereNull('an.deleted_at')
            ->selectRaw('an.id, an.name, COUNT(fp.santri_id) as unique_santris, SUM(fp.cases_count) as total_cases')
            ->groupBy('an.id', 'an.name')
            ->orderByDesc('unique_santris')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'unique_santris' => (int) $row->unique_santris,
                'total_cases' => (int) $row->total_cases,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string, permissions_count: int, violations_count: int}>
     */
    private function topAreasByViolation(array $period): array
    {
        $permissionCounts = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when(
                $period['from'] && $period['to'],
                fn ($query) => $query->whereBetween('sp.start_date', [
                    $period['from']->toDateString(),
                    $period['to']->toDateString(),
                ])
            )
            ->selectRaw('s.area_id, a.name, COUNT(sp.id) as permissions_count')
            ->groupBy('s.area_id', 'a.name')
            ->get()
            ->keyBy(fn ($row): int => (int) ($row->area_id ?? 0));

        $violationCounts = DB::table('santri_violations as v')
            ->join('santri_permissions as sp', 'sp.id', '=', 'v.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('v.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when(
                $period['from'] && $period['to'],
                fn ($query) => $query->whereBetween('v.created_at', [
                    $period['from']->startOfDay(),
                    $period['to']->endOfDay(),
                ])
            )
            ->selectRaw('s.area_id, a.name, COUNT(v.id) as violations_count')
            ->groupBy('s.area_id', 'a.name')
            ->get()
            ->keyBy(fn ($row): int => (int) ($row->area_id ?? 0));

        return $permissionCounts->keys()
            ->merge($violationCounts->keys())
            ->unique()
            ->map(function (int $areaId) use ($permissionCounts, $violationCounts): array {
                $permissions = $permissionCounts->get($areaId);
                $violations = $violationCounts->get($areaId);

                return [
                    'id' => $areaId,
                    'name' => $permissions?->name ?? $violations?->name ?? 'Tanpa Area',
                    'permissions_count' => (int) ($permissions?->permissions_count ?? 0),
                    'violations_count' => (int) ($violations?->violations_count ?? 0),
                ];
            })
            ->sortByDesc(fn (array $row): int => $row['violations_count'])
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string, total_permissions: int, unique_santris: int}>
     */
    private function topInstitutions(array $period): array
    {
        return DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->leftJoin('formal_institutions as fi', 'fi.id', '=', 'fic.formal_institution_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('fic.deleted_at')
            ->whereNull('fi.deleted_at')
            ->when(
                $period['from'] && $period['to'],
                fn ($query) => $query->whereBetween('sp.start_date', [
                    $period['from']->toDateString(),
                    $period['to']->toDateString(),
                ])
            )
            ->selectRaw('fi.id, fi.name, COUNT(sp.id) as total_permissions, COUNT(DISTINCT sp.santri_id) as unique_santris')
            ->groupBy('fi.id', 'fi.name')
            ->orderByDesc('total_permissions')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) ($row->id ?? 0),
                'name' => $row->name ?? 'Tanpa Lembaga',
                'total_permissions' => (int) $row->total_permissions,
                'unique_santris' => (int) $row->unique_santris,
            ])
            ->all();
    }

    // ════════════════════════════════════════════════════════════════
    // 2. DOK — DEDUPLIKASI SANTRI SAKIT (1 SANTRI = 1 PENYAKIT)
    // ════════════════════════════════════════════════════════════════

    /**
     * @return array<string, mixed>
     */
    public function dokSummary(array $period, ?int $areaId = null, ?int $serviceTypeId = null): array
    {
        $from = $period['from'];
        $to = $period['to'];
        $chartFrom = $period['chart_from'];
        $chartTo = $period['chart_to'];
        $granularity = $period['granularity'];
        $buckets = $this->buildBuckets($chartFrom, $chartTo, $granularity);

        // 2a. Jumlah perizinan sakit berdasarkan status (tanpa join pivot!)
        $statusBreakdown = $this->permissionStatusBreakdown($period, true, $areaId, $serviceTypeId);
        $totalSickPermissions = array_sum(array_column($statusBreakdown, 'count'));

        $uniqueSickSantris = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->where('sp.is_sick', true)
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($serviceTypeId, fn ($q) => $q->where('sp.service_type_id', $serviceTypeId))
            ->distinct('sp.santri_id')
            ->count('sp.santri_id');

        // 2b. Fluktuasi berdasarkan ANAMNESIA (1 santri hanya dihitung 1x per anamnesia pada kejadian pertama)
        $anamnesiaFirstSub = DB::table('permission_anamnesias as pa')
            ->join('santri_permissions as sp', 'sp.id', '=', 'pa.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->where('sp.is_sick', true)
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($serviceTypeId, fn ($q) => $q->where('sp.service_type_id', $serviceTypeId))
            ->selectRaw('pa.anamnesia_id, sp.santri_id, MIN(sp.start_date) as first_date, COUNT(sp.id) as cases_count')
            ->groupBy('pa.anamnesia_id', 'sp.santri_id');

        $anamnesiaBreakdown = DB::query()
            ->fromSub($anamnesiaFirstSub, 'fp')
            ->join('anamnesias as an', 'an.id', '=', 'fp.anamnesia_id')
            ->whereNull('an.deleted_at')
            ->selectRaw('an.id, an.name, COUNT(fp.santri_id) as unique_santris, SUM(fp.cases_count) as total_cases')
            ->groupBy('an.id', 'an.name')
            ->orderByDesc('unique_santris')
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'name' => $r->name,
                'unique_santris' => (int) $r->unique_santris,
                'total_cases' => (int) $r->total_cases,
            ])
            ->all();

        $topAnamnesiaIds = array_column(array_slice($anamnesiaBreakdown, 0, 5), 'id');
        $fpBucketSql = $this->bucketSql('fp.first_date', $granularity);

        $anamnesiaTrendRows = empty($topAnamnesiaIds)
            ? collect()
            : DB::query()
                ->fromSub($anamnesiaFirstSub, 'fp')
                ->whereIn('fp.anamnesia_id', $topAnamnesiaIds)
                ->whereBetween('fp.first_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
                ->selectRaw("fp.anamnesia_id, {$fpBucketSql} as bucket, COUNT(fp.santri_id) as total")
                ->groupBy('fp.anamnesia_id')
                ->groupByRaw($fpBucketSql)
                ->get();

        $anamnesiaDatasets = $this->buildMultiSeriesDatasets(
            topItems: array_slice($anamnesiaBreakdown, 0, 5),
            rows: $anamnesiaTrendRows,
            idColumn: 'anamnesia_id',
            bucketKeys: $buckets['keys'],
        );

        // 2c. Fluktuasi berdasarkan AREA (1 santri unik per area)
        $areaFirstSub = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->where('sp.is_sick', true)
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($serviceTypeId, fn ($q) => $q->where('sp.service_type_id', $serviceTypeId))
            ->selectRaw('s.area_id, sp.santri_id, MIN(sp.start_date) as first_date, COUNT(sp.id) as cases_count')
            ->groupBy('s.area_id', 'sp.santri_id');

        $areaBreakdown = DB::query()
            ->fromSub($areaFirstSub, 'fa')
            ->leftJoin('areas as a', 'a.id', '=', 'fa.area_id')
            ->whereNull('a.deleted_at')
            ->selectRaw('a.id, a.name, COUNT(fa.santri_id) as unique_santris, SUM(fa.cases_count) as total_cases')
            ->groupBy('a.id', 'a.name')
            ->orderByDesc('unique_santris')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id !== null ? (int) $r->id : 0,
                'name' => $r->name ?? 'Tanpa Area',
                'unique_santris' => (int) $r->unique_santris,
                'total_cases' => (int) $r->total_cases,
            ])
            ->all();

        $topAreaIds = array_column(array_slice($areaBreakdown, 0, 5), 'id');
        $faBucketSql = $this->bucketSql('fa.first_date', $granularity);

        $areaTrendRows = empty($topAreaIds)
            ? collect()
            : DB::query()
                ->fromSub($areaFirstSub, 'fa')
                ->whereIn(DB::raw('COALESCE(fa.area_id, 0)'), $topAreaIds)
                ->whereBetween('fa.first_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
                ->selectRaw("COALESCE(fa.area_id, 0) as group_id, {$faBucketSql} as bucket, COUNT(fa.santri_id) as total")
                ->groupByRaw("COALESCE(fa.area_id, 0), {$faBucketSql}")
                ->get();

        $areaDatasets = $this->buildMultiSeriesDatasets(
            topItems: array_slice($areaBreakdown, 0, 5),
            rows: $areaTrendRows,
            idColumn: 'group_id',
            bucketKeys: $buckets['keys'],
        );

        // 2d. Fluktuasi berdasarkan TIPE PELAYANAN (1 santri unik per tipe pelayanan)
        $serviceFirstSub = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->where('sp.is_sick', true)
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($serviceTypeId, fn ($q) => $q->where('sp.service_type_id', $serviceTypeId))
            ->selectRaw('sp.service_type_id, sp.santri_id, MIN(sp.start_date) as first_date, COUNT(sp.id) as cases_count')
            ->groupBy('sp.service_type_id', 'sp.santri_id');

        $serviceBreakdown = DB::query()
            ->fromSub($serviceFirstSub, 'fs')
            ->leftJoin('service_types as st', 'st.id', '=', 'fs.service_type_id')
            ->whereNull('st.deleted_at')
            ->selectRaw('st.id, st.name, COUNT(fs.santri_id) as unique_santris, SUM(fs.cases_count) as total_cases')
            ->groupBy('st.id', 'st.name')
            ->orderByDesc('unique_santris')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id !== null ? (int) $r->id : 0,
                'name' => $r->name ?? 'Belum Ditentukan',
                'unique_santris' => (int) $r->unique_santris,
                'total_cases' => (int) $r->total_cases,
            ])
            ->all();

        $topServiceIds = array_column(array_slice($serviceBreakdown, 0, 5), 'id');
        $fsBucketSql = $this->bucketSql('fs.first_date', $granularity);

        $serviceTrendRows = empty($topServiceIds)
            ? collect()
            : DB::query()
                ->fromSub($serviceFirstSub, 'fs')
                ->whereIn(DB::raw('COALESCE(fs.service_type_id, 0)'), $topServiceIds)
                ->whereBetween('fs.first_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
                ->selectRaw("COALESCE(fs.service_type_id, 0) as group_id, {$fsBucketSql} as bucket, COUNT(fs.santri_id) as total")
                ->groupByRaw("COALESCE(fs.service_type_id, 0), {$fsBucketSql}")
                ->get();

        $serviceDatasets = $this->buildMultiSeriesDatasets(
            topItems: array_slice($serviceBreakdown, 0, 5),
            rows: $serviceTrendRows,
            idColumn: 'group_id',
            bucketKeys: $buckets['keys'],
        );

        return [
            'status_breakdown' => $statusBreakdown,
            'total_sick_permissions' => $totalSickPermissions,
            'unique_sick_santris' => $uniqueSickSantris,
            'anamnesia_breakdown' => $anamnesiaBreakdown,
            'anamnesia_chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => $anamnesiaDatasets,
            ],
            'area_breakdown' => $areaBreakdown,
            'area_chart' => [
                'type' => 'bar',
                'labels' => $buckets['labels'],
                'datasets' => $areaDatasets,
                'stacked' => true,
            ],
            'service_breakdown' => $serviceBreakdown,
            'service_chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => $serviceDatasets,
            ],
            'service_doughnut' => [
                'type' => 'doughnut',
                'labels' => array_column($serviceBreakdown, 'name'),
                'datasets' => [[
                    'data' => array_column($serviceBreakdown, 'unique_santris'),
                    'backgroundColor' => array_slice(self::PALETTE, 0, max(1, count($serviceBreakdown))),
                    'borderWidth' => 0,
                ]],
            ],
        ];
    }

    // ════════════════════════════════════════════════════════════════
    // 3. KAMTIB — PERIZINAN, PELANGGARAN, PERPANJANGAN & VERIFIKASI
    // ════════════════════════════════════════════════════════════════

    /**
     * @return array<string, mixed>
     */
    public function kamtibSummary(array $period, ?int $areaId = null): array
    {
        $from = $period['from'];
        $to = $period['to'];
        $chartFrom = $period['chart_from'];
        $chartTo = $period['chart_to'];
        $granularity = $period['granularity'];
        $buckets = $this->buildBuckets($chartFrom, $chartTo, $granularity);

        // Totals
        $totalPermissions = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->count('sp.id');

        $violationStats = DB::table('santri_violations as v')
            ->join('santri_permissions as sp', 'sp.id', '=', 'v.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('v.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('v.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw('COUNT(v.id) as total')
            ->selectRaw('SUM(CASE WHEN v.is_verified = 0 THEN 1 ELSE 0 END) as unverified')
            ->selectRaw('SUM(CASE WHEN v.is_exemption = 1 THEN 1 ELSE 0 END) as exempted')
            ->first();

        $extensionStats = DB::table('permission_extensions as pe')
            ->join('santri_permissions as sp', 'sp.id', '=', 'pe.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('pe.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('pe.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw('COUNT(pe.id) as total')
            ->selectRaw('SUM(CASE WHEN pe.is_due = 1 THEN 1 ELSE 0 END) as late_count')
            ->first();

        // Tren waktu: Perizinan vs Pelanggaran vs Perpanjangan
        $pBucket = $this->bucketSql('sp.start_date', $granularity);
        $permTrend = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereBetween('sp.start_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw("{$pBucket} as bucket, COUNT(sp.id) as total")
            ->groupByRaw($pBucket)
            ->pluck('total', 'bucket');

        $vBucket = $this->bucketSql('v.created_at', $granularity);
        $vioTrend = DB::table('santri_violations as v')
            ->join('santri_permissions as sp', 'sp.id', '=', 'v.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('v.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereBetween('v.created_at', [$chartFrom->startOfDay(), $chartTo->endOfDay()])
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw("{$vBucket} as bucket, COUNT(v.id) as total")
            ->groupByRaw($vBucket)
            ->pluck('total', 'bucket');

        $eBucket = $this->bucketSql('pe.created_at', $granularity);
        $extTrend = DB::table('permission_extensions as pe')
            ->join('santri_permissions as sp', 'sp.id', '=', 'pe.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->whereNull('pe.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereBetween('pe.created_at', [$chartFrom->startOfDay(), $chartTo->endOfDay()])
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw("{$eBucket} as bucket, COUNT(pe.id) as total")
            ->groupByRaw($eBucket)
            ->pluck('total', 'bucket');

        // Fluktuasi berdasarkan AREA (perizinan & pelanggaran)
        $permByArea = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw('s.area_id, a.name, COUNT(sp.id) as total')
            ->groupBy('s.area_id', 'a.name')
            ->get()
            ->keyBy(fn ($r) => (int) ($r->area_id ?? 0));

        $vioByArea = DB::table('santri_violations as v')
            ->join('santri_permissions as sp', 'sp.id', '=', 'v.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('v.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('v.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw('s.area_id, a.name, COUNT(v.id) as total')
            ->groupBy('s.area_id', 'a.name')
            ->get()
            ->keyBy(fn ($r) => (int) ($r->area_id ?? 0));

        $areaKeys = $permByArea->keys()->merge($vioByArea->keys())->unique()->values();
        $areaBreakdown = $areaKeys->map(function (int $key) use ($permByArea, $vioByArea): array {
            $name = $permByArea->get($key)?->name ?? $vioByArea->get($key)?->name ?? 'Tanpa Area';

            return [
                'id' => $key,
                'name' => $name,
                'permissions_count' => (int) ($permByArea->get($key)?->total ?? 0),
                'violations_count' => (int) ($vioByArea->get($key)?->total ?? 0),
            ];
        })->sortByDesc(fn ($r) => $r['permissions_count'] + $r['violations_count'])->values()->all();

        // Fluktuasi berdasarkan AREA & KAMAR
        $permByRoom = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw("s.area_id, a.name as area_name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-') as room_number, COUNT(sp.id) as total")
            ->groupByRaw("s.area_id, a.name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-')")
            ->get()
            ->keyBy(fn ($r) => ((int) ($r->area_id ?? 0)).'|'.$r->room_number);

        $vioByRoom = DB::table('santri_violations as v')
            ->join('santri_permissions as sp', 'sp.id', '=', 'v.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('v.deleted_at')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('v.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->selectRaw("s.area_id, a.name as area_name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-') as room_number, COUNT(v.id) as total")
            ->groupByRaw("s.area_id, a.name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-')")
            ->get()
            ->keyBy(fn ($r) => ((int) ($r->area_id ?? 0)).'|'.$r->room_number);

        $roomBreakdown = $permByRoom->keys()->merge($vioByRoom->keys())->unique()->map(function (string $key) use ($permByRoom, $vioByRoom): array {
            $p = $permByRoom->get($key);
            $v = $vioByRoom->get($key);

            return [
                'area_name' => $p?->area_name ?? $v?->area_name ?? 'Tanpa Area',
                'room_number' => $p?->room_number ?? $v?->room_number ?? '-',
                'permissions_count' => (int) ($p?->total ?? 0),
                'violations_count' => (int) ($v?->total ?? 0),
            ];
        })->sortByDesc(fn ($r) => ($r['violations_count'] * 2) + $r['permissions_count'])->take(15)->values()->all();

        // Akses cepat perizinan belum diverifikasi (semua waktu — antrean aktif)
        $pendingVerifications = SantriPermission::query()
            ->with(['santri.area:id,name', 'santri.formalInstitutionClass:id,name', 'permissionType:id,name', 'serviceType:id,name'])
            ->where('regulation_status', 'menunggu_verifikasi_kamtib')
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->when($areaId, fn ($q) => $q->whereHas('santri', fn ($s) => $s->where('area_id', $areaId)))
            ->oldest('created_at')
            ->limit(10)
            ->get();

        $pendingCount = SantriPermission::query()
            ->where('regulation_status', 'menunggu_verifikasi_kamtib')
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->when($areaId, fn ($q) => $q->whereHas('santri', fn ($s) => $s->where('area_id', $areaId)))
            ->count();

        return [
            'kpi' => [
                'total_permissions' => $totalPermissions,
                'total_violations' => (int) ($violationStats->total ?? 0),
                'unverified_violations' => (int) ($violationStats->unverified ?? 0),
                'exempted_violations' => (int) ($violationStats->exempted ?? 0),
                'total_extensions' => (int) ($extensionStats->total ?? 0),
                'late_extensions' => (int) ($extensionStats->late_count ?? 0),
                'pending_verifications' => $pendingCount,
            ],
            'trend_chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [
                    [
                        'label' => 'Perizinan',
                        'data' => array_map(fn ($k) => (int) ($permTrend->get($k) ?? 0), $buckets['keys']),
                        'borderColor' => '#0284c7',
                        'backgroundColor' => 'rgba(2, 132, 199, 0.12)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                    [
                        'label' => 'Pelanggaran',
                        'data' => array_map(fn ($k) => (int) ($vioTrend->get($k) ?? 0), $buckets['keys']),
                        'borderColor' => '#e11d48',
                        'backgroundColor' => '#e11d48',
                        'tension' => 0.35,
                        'fill' => false,
                    ],
                    [
                        'label' => 'Perpanjangan',
                        'data' => array_map(fn ($k) => (int) ($extTrend->get($k) ?? 0), $buckets['keys']),
                        'borderColor' => '#f59e0b',
                        'backgroundColor' => '#f59e0b',
                        'tension' => 0.35,
                        'fill' => false,
                    ],
                ],
            ],
            'area_breakdown' => $areaBreakdown,
            'area_chart' => [
                'type' => 'bar',
                'labels' => array_column($areaBreakdown, 'name'),
                'datasets' => [
                    [
                        'label' => 'Perizinan',
                        'data' => array_column($areaBreakdown, 'permissions_count'),
                        'backgroundColor' => '#0284c7',
                        'borderRadius' => 6,
                    ],
                    [
                        'label' => 'Pelanggaran',
                        'data' => array_column($areaBreakdown, 'violations_count'),
                        'backgroundColor' => '#e11d48',
                        'borderRadius' => 6,
                    ],
                ],
            ],
            'room_breakdown' => $roomBreakdown,
            'room_chart' => [
                'type' => 'bar',
                'horizontal' => true,
                'labels' => array_map(fn ($r) => $r['area_name'].' · Kmr '.$r['room_number'], array_slice($roomBreakdown, 0, 10)),
                'datasets' => [
                    [
                        'label' => 'Perizinan',
                        'data' => array_column(array_slice($roomBreakdown, 0, 10), 'permissions_count'),
                        'backgroundColor' => '#0284c7',
                        'borderRadius' => 4,
                    ],
                    [
                        'label' => 'Pelanggaran',
                        'data' => array_column(array_slice($roomBreakdown, 0, 10), 'violations_count'),
                        'backgroundColor' => '#e11d48',
                        'borderRadius' => 4,
                    ],
                ],
            ],
            'pending_verifications' => $pendingVerifications,
        ];
    }

    // ════════════════════════════════════════════════════════════════
    // 4. BK — PERIZINAN HARI INI, KESELURUHAN, SURAT & LEMBAGA/AREA/KAMAR
    // ════════════════════════════════════════════════════════════════

    /**
     * @return array<string, mixed>
     */
    public function bkSummary(array $period, ?int $institutionId = null, ?int $areaId = null): array
    {
        $from = $period['from'];
        $to = $period['to'];
        $chartFrom = $period['chart_from'];
        $chartTo = $period['chart_to'];
        $granularity = $period['granularity'];
        $buckets = $this->buildBuckets($chartFrom, $chartTo, $granularity);
        $today = CarbonImmutable::today();

        // Base filter helper untuk lembaga & area
        $applyOrgFilters = function ($query) use ($institutionId, $areaId): void {
            $query->whereNull('sp.deleted_at')
                ->whereNull('s.deleted_at')
                ->whereNull('fic.deleted_at');
            if ($areaId) {
                $query->where('s.area_id', $areaId);
            }
            if ($institutionId) {
                $query->where('fic.formal_institution_id', $institutionId);
            }
        };

        // KPI: Hari ini, Keseluruhan, dan Surat Tercetak
        $todayCreated = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->whereDate('sp.created_at', $today->toDateString())
            ->tap($applyOrgFilters)
            ->count('sp.id');

        $todayStarting = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->whereDate('sp.start_date', $today->toDateString())
            ->tap($applyOrgFilters)
            ->count('sp.id');

        $totalAllTime = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->tap($applyOrgFilters)
            ->count('sp.id');

        $totalInPeriod = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->tap($applyOrgFilters)
            ->count('sp.id');

        $letterStats = DB::table('permission_letters as pl')
            ->join('santri_permissions as sp', 'sp.id', '=', 'pl.santri_permission_id')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->when($institutionId, fn ($q) => $q->where('pl.formal_institution_id', $institutionId))
            ->when($areaId, fn ($q) => $q->where('s.area_id', $areaId))
            ->when($institutionId, fn ($q) => $q->where('fic.formal_institution_id', $institutionId))
            ->when($from && $to, fn ($q) => $q->whereBetween('pl.created_at', [$from->startOfDay(), $to->endOfDay()]))
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('fic.deleted_at')
            ->whereNull('pl.deleted_at')
            ->selectRaw('COUNT(pl.id) as total_letters')
            ->selectRaw('SUM(CASE WHEN pl.print_count > 0 THEN 1 ELSE 0 END) as printed_unique')
            ->selectRaw('COALESCE(SUM(pl.print_count), 0) as total_prints')
            ->selectRaw('SUM(CASE WHEN pl.print_count = 0 AND pl.status = 1 THEN 1 ELSE 0 END) as unprinted')
            ->first();

        // Tren Fluktuasi Perizinan per Periode
        $bkBucket = $this->bucketSql('sp.start_date', $granularity);
        $trendRows = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->whereBetween('sp.start_date', [$chartFrom->toDateString(), $chartTo->toDateString()])
            ->tap($applyOrgFilters)
            ->selectRaw("{$bkBucket} as bucket")
            ->selectRaw('SUM(CASE WHEN sp.is_sick = 1 THEN 1 ELSE 0 END) as sick')
            ->selectRaw('SUM(CASE WHEN sp.is_sick = 0 THEN 1 ELSE 0 END) as necessity')
            ->groupByRaw($bkBucket)
            ->get()
            ->keyBy('bucket');

        // Fluktuasi berdasarkan LEMBAGA FORMAL
        $institutionBreakdown = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->leftJoin('formal_institutions as fi', 'fi.id', '=', 'fic.formal_institution_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('fic.deleted_at')
            ->whereNull('fi.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->tap($applyOrgFilters)
            ->selectRaw('fi.id, fi.name, COUNT(sp.id) as total_permissions, COUNT(DISTINCT sp.santri_id) as unique_santris')
            ->groupBy('fi.id', 'fi.name')
            ->orderByDesc('total_permissions')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id !== null ? (int) $r->id : 0,
                'name' => $r->name ?? 'Tanpa Lembaga',
                'total_permissions' => (int) $r->total_permissions,
                'unique_santris' => (int) $r->unique_santris,
            ])
            ->all();

        // Fluktuasi berdasarkan AREA
        $areaBreakdown = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('fic.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->tap($applyOrgFilters)
            ->selectRaw('a.id, a.name, COUNT(sp.id) as total_permissions, COUNT(DISTINCT sp.santri_id) as unique_santris')
            ->groupBy('a.id', 'a.name')
            ->orderByDesc('total_permissions')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id !== null ? (int) $r->id : 0,
                'name' => $r->name ?? 'Tanpa Area',
                'total_permissions' => (int) $r->total_permissions,
                'unique_santris' => (int) $r->unique_santris,
            ])
            ->all();

        // Fluktuasi berdasarkan AREA & KAMAR
        $roomBreakdown = DB::table('santri_permissions as sp')
            ->join('santris as s', 's.id', '=', 'sp.santri_id')
            ->leftJoin('formal_institution_classes as fic', 'fic.id', '=', 's.formal_institution_class_id')
            ->leftJoin('areas as a', 'a.id', '=', 's.area_id')
            ->whereNull('sp.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNull('fic.deleted_at')
            ->whereNull('a.deleted_at')
            ->when($from && $to, fn ($q) => $q->whereBetween('sp.start_date', [$from->toDateString(), $to->toDateString()]))
            ->tap($applyOrgFilters)
            ->selectRaw("s.area_id, a.name as area_name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-') as room_number, COUNT(sp.id) as total_permissions, COUNT(DISTINCT sp.santri_id) as unique_santris")
            ->groupByRaw("s.area_id, a.name, COALESCE(NULLIF(TRIM(s.room_number), ''), '-')")
            ->orderByDesc('total_permissions')
            ->limit(15)
            ->get()
            ->map(fn ($r) => [
                'area_name' => $r->area_name ?? 'Tanpa Area',
                'room_number' => $r->room_number,
                'total_permissions' => (int) $r->total_permissions,
                'unique_santris' => (int) $r->unique_santris,
            ])
            ->all();

        // Akses cepat perizinan baru (terbaru masuk)
        $recentPermissions = SantriPermission::query()
            ->with([
                'santri.area:id,name',
                'santri.formalInstitutionClass.formalInstitution:id,name',
                'permissionType:id,name',
                'serviceType:id,name',
            ])
            ->when($areaId, fn ($q) => $q->whereHas('santri', fn ($s) => $s->where('area_id', $areaId)))
            ->when($institutionId, fn ($q) => $q->whereHas('santri.formalInstitutionClass', fn ($c) => $c->where('formal_institution_id', $institutionId)))
            ->latest('created_at')
            ->limit(10)
            ->get();

        return [
            'kpi' => [
                'today_created' => $todayCreated,
                'today_starting' => $todayStarting,
                'total_all_time' => $totalAllTime,
                'total_in_period' => $totalInPeriod,
                'printed_unique' => (int) ($letterStats->printed_unique ?? 0),
                'total_prints' => (int) ($letterStats->total_prints ?? 0),
                'unprinted_letters' => (int) ($letterStats->unprinted ?? 0),
            ],
            'trend_chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [
                    [
                        'label' => 'Izin Sakit',
                        'data' => array_map(fn ($k) => (int) ($trendRows->get($k)?->sick ?? 0), $buckets['keys']),
                        'borderColor' => '#059669',
                        'backgroundColor' => 'rgba(5, 150, 105, 0.12)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                    [
                        'label' => 'Izin Keperluan',
                        'data' => array_map(fn ($k) => (int) ($trendRows->get($k)?->necessity ?? 0), $buckets['keys']),
                        'borderColor' => '#0284c7',
                        'backgroundColor' => 'rgba(2, 132, 199, 0.08)',
                        'tension' => 0.35,
                        'fill' => true,
                    ],
                ],
            ],
            'institution_breakdown' => $institutionBreakdown,
            'institution_chart' => [
                'type' => 'bar',
                'labels' => array_column($institutionBreakdown, 'name'),
                'datasets' => [[
                    'label' => 'Jumlah Perizinan',
                    'data' => array_column($institutionBreakdown, 'total_permissions'),
                    'backgroundColor' => '#4f46e5',
                    'borderRadius' => 6,
                ]],
            ],
            'area_breakdown' => $areaBreakdown,
            'area_chart' => [
                'type' => 'bar',
                'labels' => array_column($areaBreakdown, 'name'),
                'datasets' => [[
                    'label' => 'Jumlah Perizinan',
                    'data' => array_column($areaBreakdown, 'total_permissions'),
                    'backgroundColor' => '#0284c7',
                    'borderRadius' => 6,
                ]],
            ],
            'room_breakdown' => $roomBreakdown,
            'recent_permissions' => $recentPermissions,
        ];
    }

    /**
     * @param  array<int, array{id: int, name: string}>  $topItems
     * @param  array<int, string>  $bucketKeys
     * @return array<int, array<string, mixed>>
     */
    private function buildMultiSeriesDatasets(array $topItems, Collection $rows, string $idColumn, array $bucketKeys): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $gid = (int) $row->{$idColumn};
            $grouped[$gid][(string) $row->bucket] = (int) $row->total;
        }

        $datasets = [];
        foreach ($topItems as $index => $item) {
            $color = self::PALETTE[$index % count(self::PALETTE)];
            $seriesMap = $grouped[$item['id']] ?? [];

            $datasets[] = [
                'label' => $item['name'],
                'data' => array_map(fn ($k) => (int) ($seriesMap[$k] ?? 0), $bucketKeys),
                'borderColor' => $color,
                'backgroundColor' => $color,
                'tension' => 0.35,
                'borderRadius' => 4,
                'fill' => false,
            ];
        }

        return $datasets;
    }
}
