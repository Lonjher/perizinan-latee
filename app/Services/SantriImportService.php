<?php

namespace App\Services;

use App\Models\Area;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use App\Jobs\ImportSantriChunkJob;
use App\Models\SantriImport;
use Illuminate\Support\Facades\Bus;

class SantriImportService
{
    /**
     * Definisi panduan kolom untuk UI & pembuatan template Excel.
     *
     * @return array<int, array{column: string, required: bool, notes: string, example: string}>
     */
    public function columnGuide(): array
    {
        return [
            [
                'column' => 'nis',
                'required' => true,
                'notes' => 'Nomor Induk Santri (unik). Jika sudah ada, data santri akan <strong>diperbarui</strong>.',
                'example' => '20260001',
            ],
            [
                'column' => 'name',
                'required' => true,
                'notes' => 'Nama lengkap santri.',
                'example' => 'Ahmad Fauzi',
            ],
            [
                'column' => 'birth_place',
                'required' => false,
                'notes' => 'Tempat lahir santri.',
                'example' => 'Sumenep',
            ],
            [
                'column' => 'birth_date',
                'required' => false,
                'notes' => 'Tanggal lahir. Gunakan format <code>YYYY-MM-DD</code> atau format tanggal Excel.',
                'example' => '2010-05-14',
            ],
            [
                'column' => 'address',
                'required' => false,
                'notes' => 'Alamat asal santri.',
                'example' => 'Guluk-Guluk, Sumenep',
            ],
            [
                'column' => 'class',
                'required' => false,
                'notes' => 'Nama kelas (harus sesuai dengan data master <strong>Kelas</strong>).',
                'example' => 'VII A',
            ],
            [
                'column' => 'area',
                'required' => false,
                'notes' => 'Nama asrama/rayon (harus sesuai dengan data master <strong>Asrama / Area</strong>).',
                'example' => 'Area Timur',
            ],
            [
                'column' => 'room_number',
                'required' => false,
                'notes' => 'Nomor kamar santri.',
                'example' => '12',
            ],
            [
                'column' => 'parent_name',
                'required' => false,
                'notes' => 'Nama orang tua / wali santri.',
                'example' => 'H. Abdullah',
            ],
            [
                'column' => 'parent_phone_number',
                'required' => false,
                'notes' => 'Nomor HP/WhatsApp wali.',
                'example' => '081234567890',
            ],
            [
                'column' => 'status',
                'required' => false,
                'notes' => 'Isi <code>aktif</code> / <code>1</code> atau <code>nonaktif</code> / <code>0</code>. Default: <code>aktif</code>.',
                'example' => 'aktif',
            ],
        ];
    }

    public function buildTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Santri');

        $guide = $this->columnGuide();

        foreach ($guide as $index => $col) {
            $colLetter = Coordinate::stringFromColumnIndex($index + 1);

            // Header
            $sheet->setCellValue($colLetter . '1', $col['column']);
            $sheet->getStyle($colLetter . '1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0284C7'], // sky-600
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);

            // Baris contoh
            $sheet->setCellValueExplicit(
                $colLetter . '2',
                $col['example'],
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );

            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $sheet->freezePane('A2');

        return $spreadsheet;
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, error: string|null}
     */
    public function parseAndValidate(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rawRows = $sheet->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => 'Gagal membaca file Excel: ' . $e->getMessage()];
        }

        if (count($rawRows) < 2) {
            return ['rows' => [], 'error' => 'File tidak berisi data. Pastikan baris pertama adalah header kolom.'];
        }

        // Normalisasi header (lowercase + trim)
        $headers = array_map(
            fn($h) => Str::snake(strtolower(trim((string) $h))),
            $rawRows[0] ?? []
        );

        $requiredHeaders = ['nis', 'name', 'birth_place', 'birth_date', 'formal_institution_class_id', 'area_id', 'room_number'];
        $missing = array_diff($requiredHeaders, $headers);

        if (!empty($missing)) {
            return [
                'rows' => [],
                'error' => 'Kolom wajib tidak ditemukan: ' . implode(', ', $missing) . '. Gunakan template Excel yang disediakan.',
            ];
        }

        // Cache data referensi agar cepat
        $areaMap = Area::query()->get(['id', 'name'])
            ->mapWithKeys(fn($a) => [strtolower(trim($a->name)) => $a->id])
            ->all();

        $classMap = FormalInstitutionClass::query()->get(['id', 'name'])
            ->mapWithKeys(fn($c) => [strtolower(trim($c->name)) => $c->id])
            ->all();

        $existingNis = Santri::query()->pluck('id', 'nis')->all();

        $rows = [];
        $seenNis = [];

        foreach (array_slice($rawRows, 1) as $offset => $rawRow) {
            $rowNumber = $offset + 2;

            // Skip baris benar-benar kosong
            if (empty(array_filter($rawRow, fn($v) => trim((string) $v) !== ''))) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $colIndex => $colName) {
                if ($colName === '') {
                    continue;
                }
                $assoc[$colName] = $rawRow[$colIndex] ?? null;
            }

            $nis = trim((string) ($assoc['nis'] ?? ''));
            $name = trim((string) ($assoc['name'] ?? ''));
            $birthPlace = trim((string) ($assoc['birth_place'] ?? ''));
            $birthDateRaw = $assoc['birth_date'] ?? null;
            $className = trim((string) ($assoc['formal_institution_class_id'] ?? ''));
            $areaName = trim((string) ($assoc['area_id'] ?? ''));
            $roomNumber = trim((string) ($assoc['room_number'] ?? ''));
            $parentName = trim((string) ($assoc['parent_name'] ?? ''));
            $parentPhone = trim((string) ($assoc['parent_phone_number'] ?? ''));
            $statusRaw = strtolower(trim((string) ($assoc['status'] ?? '')));

            $errors = [];

            if ($nis === '') {
                $errors[] = 'NIS wajib diisi.';
            } elseif (isset($seenNis[$nis])) {
                $errors[] = "NIS duplikat dengan baris {$seenNis[$nis]}.";
            } else {
                $seenNis[$nis] = $rowNumber;
            }

            if ($name === '') {
                $errors[] = 'Nama santri wajib diisi.';
            }

            if ($birthPlace === '') {
                $errors[] = 'Tempat lahir wajib diisi.';
            }
            if ($birthDateRaw === null) {
                $errors[] = 'Tanggal lahir wajib diisi dengan format valid (YYYY-MM-DD).';
            }
            if ($className === '') {
                $errors[] = 'Kelas wajib diisi.';
            }
            if ($areaName === '') {
                $errors[] = 'Asrama/Area wajib diisi.';
            }
            if ($roomNumber === '') {
                $errors[] = 'Nomor kamar wajib diisi.';
            }

            $birthDate = $this->parseDate($birthDateRaw);
            if ($birthDateRaw !== null && trim((string) $birthDateRaw) !== '' && $birthDate === null) {
                $errors[] = 'Format tanggal lahir tidak valid (gunakan YYYY-MM-DD).';
            }

            $areaId = null;
            if ($areaName !== '') {
                $areaKey = strtolower($areaName);
                if (!array_key_exists($areaKey, $areaMap)) {
                    $errors[] = "Asrama/Area '{$areaName}' tidak ditemukan.";
                } else {
                    $areaId = $areaMap[$areaKey];
                }
            }

            $classId = null;
            if ($className !== '') {
                $classKey = strtolower($className);
                if (!array_key_exists($classKey, $classMap)) {
                    $errors[] = "Kelas '{$className}' tidak ditemukan.";
                } else {
                    $classId = $classMap[$classKey];
                }
            }

            $status = match ($statusRaw) {
                '0', 'false', 'nonaktif', 'tidak aktif', 'no' => false,
                default => true,
            };

            $action = ($nis !== '' && isset($existingNis[$nis])) ? 'update' : 'create';

            $rows[] = [
                'row' => $rowNumber,
                'valid' => empty($errors),
                'action' => $action,
                'errors' => $errors,
                'data' => [
                    'nis' => $nis,
                    'name' => $name,
                    'birth_place' => $birthPlace !== '' ? $birthPlace : null,
                    'birth_date' => $birthDate,
                    'formal_institution_class_id' => $classId,
                    'class_label' => $className !== '' ? $className : null,
                    'area_id' => $areaId,
                    'area_label' => $areaName !== '' ? $areaName : null,
                    'room_number' => $roomNumber !== '' ? $roomNumber : null,
                    'parent_name' => $parentName !== '' ? $parentName : null,
                    'parent_phone_number' => $parentPhone !== '' ? $parentPhone : null,
                    'status' => $status,
                ],
            ];
        }

        if (empty($rows)) {
            return ['rows' => [], 'error' => 'Tidak ada baris data yang dapat diproses.'];
        }

        return ['rows' => $rows, 'error' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, updated: int, skipped: int, failed: array<int, array{row: int, reason: string}>}
     */
    public function import(array $rows): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = [];

        foreach ($rows as $item) {
            if (empty($item['valid'])) {
                $skipped++;
                continue;
            }

            $data = $item['data'];

            try {
                DB::transaction(function () use ($data, &$created, &$updated): void {
                    $existing = Santri::query()->where('nis', $data['nis'])->first();

                    $payload = [
                        'nis' => $data['nis'],
                        'name' => $data['name'],
                        'birth_place' => $data['birth_place'],
                        'birth_date' => $data['birth_date'],
                        'address' => $data['address'],
                        'formal_institution_class_id' => $data['formal_institution_class_id'],
                        'area_id' => $data['area_id'],
                        'room_number' => $data['room_number'],
                        'parent_name' => $data['parent_name'],
                        'parent_phone_number' => $data['parent_phone_number'],
                        'status' => $data['status'],
                    ];

                    if ($existing) {
                        $existing->update($payload);
                        $updated++;
                    } else {
                        Santri::query()->create($payload);
                        $created++;
                    }
                });
            } catch (\Throwable $e) {
                $failed[] = [
                    'row' => (int) ($item['row'] ?? 0),
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse(trim((string) $value))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Membagi baris import ke beberapa chunk dan mengirimkannya ke queue job.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function dispatchImport(array $rows, ?int $userId = null, ?string $fileName = null, int $chunkSize = 100): SantriImport
    {
        $import = SantriImport::query()->create([
            'user_id' => $userId,
            'file_name' => $fileName,
            'status' => 'pending',
            'total_rows' => count($rows),
            'processed_rows' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
            'failures' => [],
        ]);

        $jobs = array_map(
            fn(array $chunk) => new ImportSantriChunkJob($import->id, $chunk),
            array_chunk($rows, $chunkSize)
        );

        Bus::batch($jobs)
            ->name('Import Santri #' . $import->id)
            ->allowFailures()
            ->dispatch();

        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            ImportSantriChunkJob::dispatch($import->id, $chunk);
        }

        return $import;
    }
}