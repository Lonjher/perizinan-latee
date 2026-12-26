<?php

namespace App\Services;

use App\Jobs\ImportSantriChunkJob;
use App\Models\Area;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use App\Models\SantriImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SantriImportService
{
    /** Jumlah baris yang disiapkan dropdown-nya pada template Excel */
    private const TEMPLATE_DROPDOWN_ROWS = 500;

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
                'required' => true,
                'notes' => 'Tempat lahir santri.',
                'example' => 'Sumenep',
            ],
            [
                'column' => 'birth_date',
                'required' => true,
                'notes' => 'Tanggal lahir. Gunakan format <code>YYYY-MM-DD</code> atau format tanggal Excel.',
                'example' => '2010-05-14',
            ],
            [
                'column' => 'formal_institution_class_id',
                'required' => true,
                'notes' => 'Pilih dari dropdown dengan format <code>Nama Lembaga - Nama Kelas</code> sesuai data master <strong>Kelas</strong>.',
                'example' => '',
            ],
            [
                'column' => 'area_id',
                'required' => true,
                'notes' => 'Pilih dari dropdown asrama/rayon sesuai data master <strong>Asrama / Area</strong>.',
                'example' => '',
            ],
            [
                'column' => 'room_number',
                'required' => true,
                'notes' => 'Pilih dari dropdown nomor kamar (otomatis menyesuaikan <code>room_count</code> dari area yang dipilih).',
                'example' => '',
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
                'notes' => 'Pilih <code>aktif</code> / <code>nonaktif</code>. Default: <code>aktif</code>.',
                'example' => 'aktif',
            ],
        ];
    }

    public function buildTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Santri');

        $classes = FormalInstitutionClass::query()
            ->with('formalInstitution:id,name')
            ->get(['id', 'name', 'formal_institution_id'])
            ->map(function (FormalInstitutionClass $class): string {
                $institutionName = trim((string) ($class->formalInstitution?->name ?? ''));
                $className = trim($class->name);

                return $institutionName !== ''
                    ? "{$institutionName} - {$className}"
                    : $className;
            })
            ->sort()
            ->values();

        $areas = Area::query()
            ->orderBy('name')
            ->get(['id', 'name', 'room_count']);

        $firstClass = $classes->first() ?? '';
        $firstArea = $areas->first();
        $firstAreaName = $firstArea?->name ?? '';
        $firstRoom = ($firstArea && $firstArea->room_count > 0) ? '1' : '';

        $guide = $this->columnGuide();
        $colIndexByName = [];

        foreach ($guide as $index => $col) {
            $colLetter = Coordinate::stringFromColumnIndex($index + 1);
            $colIndexByName[$col['column']] = $colLetter;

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

            // Baris contoh (otomatis isi contoh kelas/area/kamar dari data DB)
            $example = match ($col['column']) {
                'formal_institution_class_id' => $firstClass,
                'area_id' => $firstAreaName,
                'room_number' => $firstRoom,
                default => $col['example'],
            };

            $sheet->setCellValueExplicit($colLetter . '2', (string) $example, DataType::TYPE_STRING);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        // Buat sheet Referensi tersembunyi untuk sumber dropdown
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi');

        // Kolom A: Daftar Kelas
        $refSheet->setCellValue('A1', 'Kelas');
        foreach ($classes as $i => $className) {
            $refSheet->setCellValueExplicit('A' . ($i + 2), (string) $className, DataType::TYPE_STRING);
        }

        // Kolom B: Daftar Area, Kolom C: Nama Named Range kamar untuk VLOOKUP
        $refSheet->setCellValue('B1', 'Area');
        $refSheet->setCellValue('C1', 'RoomRangeKey');

        foreach ($areas as $i => $area) {
            $row = $i + 2;
            $rangeName = 'ROOM_AREA_' . $area->id;

            $refSheet->setCellValueExplicit('B' . $row, (string) $area->name, DataType::TYPE_STRING);
            $refSheet->setCellValueExplicit('C' . $row, $rangeName, DataType::TYPE_STRING);

            // Daftar nomor kamar untuk area ini ditaruh di kolom D, E, F, ...
            $roomColLetter = Coordinate::stringFromColumnIndex(4 + $i);
            $refSheet->setCellValue($roomColLetter . '1', $rangeName);

            $roomCount = max(0, (int) $area->room_count);
            if ($roomCount > 0) {
                for ($r = 1; $r <= $roomCount; $r++) {
                    $refSheet->setCellValueExplicit($roomColLetter . ($r + 1), (string) $r, DataType::TYPE_STRING);
                }

                $spreadsheet->addNamedRange(
                    new NamedRange(
                        $rangeName,
                        $refSheet,
                        '$' . $roomColLetter . '$2:$' . $roomColLetter . '$' . ($roomCount + 1)
                    )
                );
            }
        }

        // Sembunyikan sheet Referensi agar tidak sengaja diubah user
        $refSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        // Terapkan dropdown ke baris 2 s.d. TEMPLATE_DROPDOWN_ROWS
        $maxRow = self::TEMPLATE_DROPDOWN_ROWS;
        $classCol = $colIndexByName['formal_institution_class_id'];
        $areaCol = $colIndexByName['area_id'];
        $roomCol = $colIndexByName['room_number'];
        $statusCol = $colIndexByName['status'];

        $classFormula = $classes->isNotEmpty()
            ? '=Referensi!$A$2:$A$' . ($classes->count() + 1)
            : null;

        $areaCount = $areas->count();
        $areaFormula = $areaCount > 0
            ? '=Referensi!$B$2:$B$' . ($areaCount + 1)
            : null;

        $areaLookupRange = $areaCount > 0
            ? 'Referensi!$B$2:$C$' . ($areaCount + 1)
            : null;

        for ($r = 2; $r <= $maxRow; $r++) {
            // Dropdown Kelas
            if ($classFormula !== null) {
                $this->applyListValidation(
                    sheet: $sheet,
                    cell: $classCol . $r,
                    formula: $classFormula,
                    promptTitle: 'Pilih Kelas',
                    promptMessage: 'Silakan pilih kelas dari daftar yang tersedia.',
                    errorMessage: 'Kelas tidak valid. Pilih dari daftar dropdown.'
                );
            }

            // Dropdown Area / Asrama
            if ($areaFormula !== null) {
                $this->applyListValidation(
                    sheet: $sheet,
                    cell: $areaCol . $r,
                    formula: $areaFormula,
                    promptTitle: 'Pilih Asrama / Area',
                    promptMessage: 'Silakan pilih asrama/area dari daftar yang tersedia.',
                    errorMessage: 'Area tidak valid. Pilih dari daftar dropdown.'
                );
            }

            // Dropdown Nomor Kamar (menyesuaikan room_count dari area yang dipilih)
            if ($areaLookupRange !== null) {
                $this->applyListValidation(
                    sheet: $sheet,
                    cell: $roomCol . $r,
                    formula: '=INDIRECT(VLOOKUP(' . $areaCol . $r . ',' . $areaLookupRange . ',2,FALSE))',
                    promptTitle: 'Pilih Nomor Kamar',
                    promptMessage: 'Pilih area terlebih dahulu untuk menampilkan nomor kamar yang sesuai.',
                    errorMessage: 'Nomor kamar tidak sesuai dengan area yang dipilih.'
                );
            }

            // Dropdown Status
            $this->applyListValidation(
                sheet: $sheet,
                cell: $statusCol . $r,
                formula: '"aktif,nonaktif"',
                promptTitle: 'Pilih Status',
                promptMessage: 'Pilih aktif atau nonaktif.',
                errorMessage: 'Status hanya boleh aktif atau nonaktif.'
            );
        }

        $sheet->freezePane('A2');
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function applyListValidation(
        Worksheet $sheet,
        string $cell,
        string $formula,
        string $promptTitle,
        string $promptMessage,
        string $errorMessage
    ): void {
        $validation = $sheet->getCell($cell)->getDataValidation();
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setShowErrorMessage(true);
        $validation->setShowDropDown(true);
        $validation->setErrorTitle('Input Tidak Valid');
        $validation->setError($errorMessage);
        $validation->setPromptTitle($promptTitle);
        $validation->setPrompt($promptMessage);
        $validation->setFormula1($formula);
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, error: string|null}
     */
    public function parseAndValidate(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getSheet(0);
            $rawRows = $sheet->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => 'Gagal membaca file Excel: ' . $e->getMessage()];
        }

        if (count($rawRows) < 2) {
            return ['rows' => [], 'error' => 'File tidak berisi data. Pastikan baris pertama adalah header kolom.'];
        }

        // Normalisasi header (lowercase + trim)
        $headers = array_map(
            fn ($h) => Str::snake(strtolower(trim((string) $h))),
            $rawRows[0] ?? []
        );

        $requiredHeaders = ['nis', 'name', 'birth_place', 'birth_date', 'formal_institution_class_id', 'area_id', 'room_number'];
        $missing = array_diff($requiredHeaders, $headers);

        if (! empty($missing)) {
            return [
                'rows' => [],
                'error' => 'Kolom wajib tidak ditemukan: ' . implode(', ', $missing) . '. Gunakan template Excel yang disediakan.',
            ];
        }

        // Cache data referensi agar cepat
        $areas = Area::query()->get(['id', 'name', 'room_count']);
        $areaMap = $areas
            ->mapWithKeys(fn ($a) => [strtolower(trim($a->name)) => $a])
            ->all();

        $classMap = [];
        $classNameCounts = [];
        $classRecords = FormalInstitutionClass::query()
            ->with('formalInstitution:id,name')
            ->get(['id', 'name', 'formal_institution_id']);

        foreach ($classRecords as $c) {
            $institutionName = trim((string) ($c->formalInstitution?->name ?? ''));
            $classNameOnly = trim($c->name);
            $fullLabel = $institutionName !== ''
                ? "{$institutionName} - {$classNameOnly}"
                : $classNameOnly;

            $classMap[strtolower($fullLabel)] = $c->id;

            $shortKey = strtolower($classNameOnly);
            $classNameCounts[$shortKey] = ($classNameCounts[$shortKey] ?? 0) + 1;
        }

        // Izinkan input nama kelas saja jika nama tersebut unik (tidak ada di lembaga lain)
        foreach ($classRecords as $c) {
            $shortKey = strtolower(trim($c->name));
            if (($classNameCounts[$shortKey] ?? 0) === 1 && ! array_key_exists($shortKey, $classMap)) {
                $classMap[$shortKey] = $c->id;
            }
        }

        $existingNis = Santri::query()->pluck('id', 'nis')->all();

        $rows = [];
        $seenNis = [];

        foreach (array_slice($rawRows, 1) as $offset => $rawRow) {
            $rowNumber = $offset + 2;

            // Skip baris benar-benar kosong
            if (empty(array_filter($rawRow, fn ($v) => trim((string) $v) !== ''))) {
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

            $birthDate = $this->parseDate($birthDateRaw);
            if ($birthDateRaw === null || trim((string) $birthDateRaw) === '') {
                $errors[] = 'Tanggal lahir wajib diisi.';
            } elseif ($birthDate === null) {
                $errors[] = 'Format tanggal lahir tidak valid (gunakan YYYY-MM-DD).';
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

            $areaId = null;
            if ($areaName !== '') {
                $areaKey = strtolower($areaName);
                if (! array_key_exists($areaKey, $areaMap)) {
                    $errors[] = "Asrama/Area '{$areaName}' tidak ditemukan.";
                } else {
                    $area = $areaMap[$areaKey];
                    $areaId = $area->id;

                    // Validasi nomor kamar terhadap room_count area tersebut
                    if ($roomNumber !== '' && $area->room_count > 0) {
                        if (! ctype_digit($roomNumber) || (int) $roomNumber < 1 || (int) $roomNumber > (int) $area->room_count) {
                            $errors[] = "Nomor kamar '{$roomNumber}' tidak valid untuk {$area->name} (1–{$area->room_count}).";
                        }
                    }
                }
            }

            $classId = null;
            if ($className !== '') {
                $classKey = strtolower($className);
                if (! array_key_exists($classKey, $classMap)) {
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
     * Membagi baris import ke beberapa chunk dan mengirimkannya ke queue job batch.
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
            fn (array $chunk) => new ImportSantriChunkJob($import->id, $chunk),
            array_chunk($rows, $chunkSize)
        );

        $batch = Bus::batch($jobs)
            ->name('Import Santri #' . $import->id)
            ->allowFailures()
            ->dispatch();

        $import->update(['batch_id' => $batch->id]);

        return $import;
    }
}