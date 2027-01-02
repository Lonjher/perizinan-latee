<?php

namespace App\Exports;

use App\Models\Santri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class SantriViolationsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly string $search = '',
        private readonly string $typeFilter = '',
        private readonly string $statusFilter = '',
        private readonly string $areaFilter = '',
    ) {}

    public function collection(): Collection
    {
        return Santri::query()
            ->whereHas('violations', fn (Builder $query) => $this->applyViolationFilters($query))
            ->when($this->search !== '', function (Builder $query): void {
                $keyword = '%'.trim($this->search).'%';
                $query->where(function (Builder $subquery) use ($keyword): void {
                    $subquery->where('name', 'like', $keyword)
                        ->orWhere('nis', 'like', $keyword);
                });
            })
            ->when($this->areaFilter !== '', fn (Builder $query) => $query->where('area_id', $this->areaFilter))
            ->with([
                'formalInstitutionClass:id,name',
                'area:id,name',
                'permissions' => fn (HasMany $query) => $query
                    ->orderBy('start_date')
                    ->with([
                        'extensions',
                        'violations' => fn (HasMany $violations) => $this->applyViolationFilters($violations),
                    ]),
            ])
            ->orderBy('name')
            ->get();
    }

    public function headings(): array
    {
        return [
            'No',
            'NIS',
            'Nama Santri',
            'Kelas',
            'Area / Asrama',
            'Riwayat Perizinan',
            'Pelanggaran Terkait',
        ];
    }

    public function map($santri): array
    {
        $this->rowNumber++;

        $permissionHistory = $santri->permissions
            ->map(function ($permission): string {
                $extensions = $permission->extensions
                    ->map(fn ($extension): string => sprintf(
                        'Perpanjangan #%d: %s → %s%s',
                        $extension->renewal_cycle,
                        $extension->last_previous_permission_date?->format('d/m/Y') ?? '—',
                        $extension->last_new_permission_date?->format('d/m/Y') ?? '—',
                        $extension->reason ? ' ('.$extension->reason.')' : '',
                    ))
                    ->implode('; ');

                return sprintf(
                    '%s–%s (%s; %s)%s',
                    $permission->start_date?->format('d/m/Y') ?? '—',
                    ($permission->effective_end_date ?? $permission->last_date)?->format('d/m/Y') ?? '—',
                    $permission->is_home ? 'Pulang' : 'Tidak pulang',
                    $permission->regulation_status->label,
                    $extensions !== '' ? '; '.$extensions : '',
                );
            })
            ->implode("\n");

        $violations = $santri->permissions
            ->flatMap(fn ($permission) => $permission->violations)
            ->map(function ($violation): string {
                $status = ! $violation->is_verified
                    ? 'Menunggu verifikasi'
                    : ($violation->is_exemption ? 'Dispensasi' : 'Selesai');
                $excuse = $violation->is_exemption && $violation->exemption_excuse
                    ? '; alasan: '.$violation->exemption_excuse
                    : '';

                return sprintf(
                    '%s, %d hari, %s, dicatat %s%s',
                    $violation->violation_type->label,
                    $violation->day_count ?? 0,
                    $status,
                    $violation->created_at?->format('d/m/Y') ?? '—',
                    $excuse,
                );
            })
            ->implode("\n");

        return [
            $this->rowNumber,
            $this->sanitizeText($santri->nis),
            $this->sanitizeText($santri->name),
            $this->sanitizeText($santri->formalInstitutionClass?->name),
            $this->sanitizeText(collect([$santri->area?->name, $santri->room_number])->filter()->implode(' / ')),
            $this->sanitizeText($permissionHistory),
            $this->sanitizeText($violations),
        ];
    }

    private function applyViolationFilters(Builder|HasMany $query): void
    {
        $query
            ->when($this->typeFilter !== '', fn (Builder $subquery) => $subquery->where('violation_type', $this->typeFilter))
            ->when($this->statusFilter === 'pending', fn (Builder $subquery) => $subquery->where('is_verified', false))
            ->when($this->statusFilter === 'verified', fn (Builder $subquery) => $subquery
                ->where('is_verified', true)
                ->where(fn (Builder $status) => $status->where('is_exemption', false)->orWhereNull('is_exemption')))
            ->when($this->statusFilter === 'exempted', fn (Builder $subquery) => $subquery
                ->where('is_verified', true)
                ->where('is_exemption', true));
    }

    private function sanitizeText(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return '—';
        }

        return preg_match('/^[=+@-]/', $text) === 1 ? "'".$text : $text;
    }
}
