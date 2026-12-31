<?php

namespace Tests\Feature\Services;

use App\Jobs\ImportSantriChunkJob;
use App\Models\Area;
use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use App\Models\SantriImport;
use App\Services\SantriImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SantriImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_parses_address_and_restores_existing_soft_deleted_santri(): void
    {
        $institution = FormalInstitution::factory()->create(['name' => 'Institution']);
        $class = FormalInstitutionClass::factory()->create([
            'name' => 'Class',
            'formal_institution_id' => $institution->id,
        ]);
        $area = Area::factory()->create(['name' => 'North', 'room_count' => 5]);
        $santri = Santri::factory()->create([
            'nis' => '20260001',
            'formal_institution_class_id' => $class->id,
            'area_id' => $area->id,
        ]);
        $santri->delete();

        $file = UploadedFile::fake()->createWithContent(
            'santri.csv',
            implode(',', [
                'nis',
                'name',
                'birth_place',
                'birth_date',
                'address',
                'formal_institution_class_id',
                'area_id',
                'room_number',
                'parent_name',
                'parent_phone_number',
                'status',
            ])."\n20260001,Updated Name,City,2010-05-14,Sample address,Institution - Class,North,1,,,aktif\n"
        );

        $result = app(SantriImportService::class)->parseAndValidate($file);

        $this->assertNull($result['error']);
        $this->assertSame('update', $result['rows'][0]['action']);
        $this->assertSame('Sample address', $result['rows'][0]['data']['address']);

        $import = SantriImport::query()->create(['total_rows' => 1]);
        (new ImportSantriChunkJob($import->id, $result['rows']))->handle();

        $restoredSantri = Santri::query()->where('nis', '20260001')->firstOrFail();
        $this->assertSame($santri->id, $restoredSantri->id);
        $this->assertSame('Sample address', $restoredSantri->address);
        $this->assertSame('Updated Name', $restoredSantri->name);
        $this->assertSame(1, $import->fresh()->updated_count);
    }
}
