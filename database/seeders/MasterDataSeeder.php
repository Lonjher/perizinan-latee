<?php

namespace Database\Seeders;

use App\Models\Anamnesia;
use App\Models\Area;
use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use App\Models\SantriPermissionType;
use App\Models\ServiceType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Lembaga Formal & Kelas
        $institutions = [
            [
                'name' => 'SMP Islam',
                'description' => 'Sekolah Menengah Pertama',
                'classes' => ['VII A', 'VII B', 'VIII A', 'VIII B', 'IX A', 'IX B'],
            ],
            [
                'name' => 'SMA Islam',
                'description' => 'Sekolah Menengah Atas',
                'classes' => ['X IPA', 'X IPS', 'XI IPA', 'XI IPS', 'XII IPA', 'XII IPS'],
            ],
            [
                'name' => 'MA',
                'description' => 'Madrasah Aliyah',
                'classes' => ['X Keagamaan', 'XI Keagamaan', 'XII Keagamaan'],
            ],
        ];

        foreach ($institutions as $instData) {
            $institution = FormalInstitution::query()->updateOrCreate(
                ['slug' => Str::slug($instData['name'])],
                [
                    'name' => $instData['name'],
                    'description' => $instData['description'],
                ]
            );

            foreach ($instData['classes'] as $className) {
                FormalInstitutionClass::query()->firstOrCreate([
                    'formal_institution_id' => $institution->getKey(),
                    'name' => $className,
                ]);
            }
        }

        // 2. Wilayah / Area Asrama
        $areas = [
            ['name' => 'Asrama Utara', 'room_count' => 10],
            ['name' => 'Asrama Selatan', 'room_count' => 10],
            ['name' => 'Asrama Timur', 'room_count' => 8],
        ];

        foreach ($areas as $area) {
            Area::query()->updateOrCreate(
                ['name' => $area['name']],
                ['room_count' => $area['room_count']]
            );
        }

        // 3. Jenis Layanan Kesehatan (sesuai catatan migration service_types)
        $serviceTypes = [
            [
                'name' => 'Rawat Inap',
                'description' => 'Perawatan inap di klinik/poskestren',
            ],
            [
                'name' => 'Rawat Jalan',
                'description' => 'Pemeriksaan dan obat tanpa menginap',
            ],
            [
                'name' => 'Rawat Rumah',
                'description' => 'Santri dipulangkan untuk pemulihan di rumah',
            ],
            [
                'name' => 'Pasien Rujuk',
                'description' => 'Dirujuk ke puskesmas atau rumah sakit luar',
            ],
        ];

        foreach ($serviceTypes as $service) {
            ServiceType::query()->updateOrCreate(
                ['slug' => Str::slug($service['name'])],
                [
                    'name' => $service['name'],
                    'description' => $service['description'],
                    'is_active' => true,
                ]
            );
        }

        // 4. Anamnesa
        $anamnesias = [
            'Demam',
            'Batuk & Pilek',
            'Sakit Perut / Maag',
            'Sakit Kepala / Pusing',
            'Cedera / Luka Ringan',
            'Alergi / Gatal-gatal',
            'Diare',
            'Sakit Gigi',
        ];

        foreach ($anamnesias as $name) {
            Anamnesia::query()->firstOrCreate(['name' => $name]);
        }

        // 5. Jenis Izin Non-Sakit
        $permissionTypes = [
            'Acara Keluarga',
            'Keperluan Sekolah / Lomba',
            'Pembuatan Dokumen (KTP/KK/Paspor)',
            'Musibah / Takziyah',
            'Kontrol Kesehatan',
        ];

        foreach ($permissionTypes as $name) {
            SantriPermissionType::query()->firstOrCreate(['name' => $name]);
        }
    }
}