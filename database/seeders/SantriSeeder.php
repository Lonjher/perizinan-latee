<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use Illuminate\Database\Seeder;

class SantriSeeder extends Seeder
{
    public function run(): void
    {
        $classMap = FormalInstitutionClass::query()->pluck('id', 'name');
        $areaMap = Area::query()->pluck('id', 'name');

        if ($classMap->isEmpty() || $areaMap->isEmpty()) {
            return;
        }

        $defaultClassId = $classMap->first();
        $defaultAreaId = $areaMap->first();

        $santris = [
            [
                'nis' => '20260001',
                'name' => 'Ahmad Fauzi',
                'birth_place' => 'Jember',
                'birth_date' => '2010-03-14',
                'class' => 'VIII A',
                'area' => 'Asrama Utara',
                'room_number' => '01',
                'parent_name' => 'Budi Santoso',
                'parent_phone_number' => '081300000001',
            ],
            [
                'nis' => '20260002',
                'name' => 'Muhammad Rizki',
                'birth_place' => 'Bondowoso',
                'birth_date' => '2009-07-22',
                'class' => 'X IPA',
                'area' => 'Asrama Selatan',
                'room_number' => '04',
                'parent_name' => 'Hendra Wijaya',
                'parent_phone_number' => '081300000002',
            ],
            [
                'nis' => '20260003',
                'name' => 'Zainul Arifin',
                'birth_place' => 'Situbondo',
                'birth_date' => '2008-11-05',
                'class' => 'XI Keagamaan',
                'area' => 'Asrama Timur',
                'room_number' => '02',
                'parent_name' => 'Slamet Riyadi',
                'parent_phone_number' => '081300000003',
            ],
            [
                'nis' => '20260004',
                'name' => 'Fajar Pratama',
                'birth_place' => 'Banyuwangi',
                'birth_date' => '2011-01-19',
                'class' => 'VII A',
                'area' => 'Asrama Utara',
                'room_number' => '03',
                'parent_name' => 'Agus Salim',
                'parent_phone_number' => '081300000004',
            ],
        ];

        foreach ($santris as $data) {
            Santri::query()->updateOrCreate(
                ['nis' => $data['nis']],
                [
                    'name' => $data['name'],
                    'birth_place' => $data['birth_place'],
                    'birth_date' => $data['birth_date'],
                    'formal_institution_class_id' => $classMap[$data['class']] ?? $defaultClassId,
                    'area_id' => $areaMap[$data['area']] ?? $defaultAreaId,
                    'room_number' => $data['room_number'],
                    'parent_name' => $data['parent_name'],
                    'parent_phone_number' => $data['parent_phone_number'],
                    'status' => true,
                ]
            );
        }
    }
}