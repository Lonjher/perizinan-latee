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
        // =====================================================
        // 1. LEMBAGA FORMAL & KELAS
        // =====================================================

        $institutions = [
            [
                'name' => 'MI 1 Annuqayah',
                'description' => 'Madrasah Ibtidaiyah 1 Annuqayah',
                'classes' => array_map('strval', range(1, 6)),
            ],
            [
                'name' => 'SPM Annuayah Latee',
                'description' => 'Satuan Pendidikan Muadhalah Annuayah Latee',
                'classes' => ['VII', 'VIII', 'IX'],
            ],
            [
                'name' => 'MTs 1 Annuqayah',
                'description' => 'Madrasah Tsanawiyah 1 Annuqayah',
                'classes' => array_merge(
                    ...array_map(
                        fn ($grade) => array_map(
                            fn ($letter) => "$grade $letter",
                            range('A', 'G')
                        ),
                        ['VII', 'VIII', 'IX']
                    )
                ),
            ],
            [
                'name' => 'MTs 2 Annuqayah',
                'description' => 'Madrasah Tsanawiyah 2 Annuqayah',
                'classes' => ['VII', 'VIII', 'IX'],
            ],
            [
                'name' => 'MA 1 Annuqayah',
                'description' => 'Madrasah Aliyah 1 Annuqayah',
                'classes' => array_merge(
                    ...array_map(
                        fn ($grade) => array_map(
                            fn ($major) => "$grade $major",
                            ['IPS 1', 'IPS 2', 'Bahasa', 'Agama', 'IPA']
                        ),
                        ['X', 'XI', 'XII']
                    )
                ),
            ],
            [
                'name' => 'MA 2 Annuayah',
                'description' => 'Madrasah Aliyah 2 Annuayah',
                'classes' => ['X', 'XI', 'XII'],
            ],
            [
                'name' => 'MAT Annuqayah',
                'description' => 'MAT Annuqayah',
                'classes' => array_merge(
                    ...array_map(
                        fn ($grade) => array_map(
                            fn ($letter) => "$grade $letter",
                            range('A', 'C')
                        ),
                        ['X', 'XI', 'XII']
                    )
                ),
            ],
            [
                'name' => 'SMA Annuqayah',
                'description' => 'Sekolah Menengah Atas Annuqayah',
                'classes' => array_merge(
                    ...array_map(
                        fn ($grade) => array_map(
                            fn ($letter) => "$grade $letter",
                            range('A', 'E')
                        ),
                        ['X', 'XI', 'XII']
                    )
                ),
            ],
            [
                'name' => 'SMK Annuqayah',
                'description' => 'Sekolah Menengah Kejuruan Annuqayah',
                'classes' => array_merge(
                    ...array_map(
                        fn ($grade) => ["$grade TKJ 1", "$grade TKJ 2"],
                        ['X', 'XI', 'XII']
                    )
                ),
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


        // =====================================================
        // 2. WILAYAH / RAYON ASRAMA PPA. LATEE
        // =====================================================

        $areas = [
            ['name' => 'Al-Bukhari', 'room_count' => 23],
            ['name' => 'AL-Ghazali', 'room_count' => 2],
            ['name' => "As-Syafi'ie", 'room_count' => 10],
            ['name' => 'LSB', 'room_count' => 9],
            ['name' => 'LSM', 'room_count' => 5],
            ['name' => 'LTQ', 'room_count' => 2],
            ['name' => 'EAL', 'room_count' => 1],
            ['name' => 'Dalfis', 'room_count' => 8],
            ['name' => 'KBS', 'room_count' => 9],
            ['name' => 'SPM', 'room_count' => 2],
        ];

        foreach ($areas as $area) {
            Area::query()->updateOrCreate(
                ['name' => $area['name']],
                ['room_count' => $area['room_count']]
            );
        }


        // =====================================================
        // 3. JENIS LAYANAN KESEHATAN
        // =====================================================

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


        // =====================================================
        // 4. ANAMNESA
        // =====================================================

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
            Anamnesia::query()->firstOrCreate([
                'name' => $name,
            ]);
        }


        // =====================================================
        // 5. JENIS IZIN NON-SAKIT
        // =====================================================

        $permissionTypes = [
            'Acara Keluarga',
            'Keperluan Sekolah / Lomba',
            'Pembuatan Dokumen (KTP/KK/Paspor)',
            'Musibah / Takziyah',
            'Kontrol Kesehatan',
        ];

        foreach ($permissionTypes as $name) {
            SantriPermissionType::query()->firstOrCreate([
                'name' => $name,
            ]);
        }
    }
}
