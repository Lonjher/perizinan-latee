<?php

namespace App\Exports;

use App\Models\PermissionLetter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PermissionLettersExport implements
    FromCollection,
    WithHeadings,
    WithMapping,
    ShouldAutoSize,
    WithStyles,
    WithTitle
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly Collection $letters,
        private readonly string $sheetTitle = 'Surat Izin'
    ) {}

    public function title(): string
    {
        $sanitized = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->sheetTitle) ?? 'Surat Izin';

        return mb_substr(trim($sanitized) !== '' ? trim($sanitized) : 'Surat Izin', 0, 31);
    }

    public function collection(): Collection
    {
        return $this->letters;
    }

    public function headings(): array
    {
        return [
            'No',
            'NIS',
            'Nama Santri',
            'Kelas',
            'Area / Asrama',
            'Sekolah Formal',
            'Tgl Berlaku Surat',
            'Kategori',
            'Pulang',
            'Jenis / Layanan',
            'Tgl Mulai Izin',
            'Tgl Akhir Awal',
            'Tgl Akhir Efektif',
            'Keterangan / Anamnesa',
            'Jumlah Perpanjangan',
            'Tgl Perpanjangan Terakhir',
            'Alasan Perpanjangan Terakhir',
        ];
    }

    /**
     * @param  PermissionLetter  $letter
     */
    public function map($letter): array
    {
        $this->rowNumber++;
        $p = $letter->permission;
        $santri = $p?->santri;
        $extensions = $p?->extensions ?? collect();
        $latestExt = $extensions->sortByDesc('renewal_cycle')->first();
        $effectiveEnd = $latestExt?->last_new_permission_date ?? $p?->effective_end_date ?? $p?->last_date;

        $keterangan = ($p?->is_sick && $p?->anamnesias?->isNotEmpty())
            ? $p->anamnesias->pluck('name')->join(', ')
            : ($p?->note_necessity ?? '—');

        return [
            $this->rowNumber,
            $santri?->nis ?? '—',
            $santri?->name ?? '—',
            $santri?->formalInstitutionClass?->name ?? '—',
            $santri?->area?->name ?? '—',
            $letter->formalInstitution?->name ?? '—',
            $letter->effective_date?->format('d/m/Y') ?? '—',
            $p?->is_sick ? 'Sakit' : 'Non-Sakit',
            $p?->is_home ? 'Pulang' : 'Tidak Pulang',
            $p?->is_sick ? ($p?->serviceType?->name ?? '—') : ($p?->permissionType?->name ?? '—'),
            $p?->start_date?->format('d/m/Y') ?? '—',
            $p?->last_date?->format('d/m/Y') ?? '—',
            $effectiveEnd?->format('d/m/Y') ?? '—',
            $this->sanitizeText($keterangan),
            $extensions->count(),
            $latestExt?->last_new_permission_date?->format('d/m/Y') ?? '—',
            $this->sanitizeText($latestExt?->reason ?? '—'),
        ];
    }

    private function sanitizeText(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return '—';
        }

        return preg_match('/^[=+@-]/', $text) === 1
            ? "'".$text
            : $text;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $this->letters->count() + 1;

        $sheet->getStyle('A1:Q1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0284C7'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getStyle("A2:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("O2:O{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        return [];
    }
}