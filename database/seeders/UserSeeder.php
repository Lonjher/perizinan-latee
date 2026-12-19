<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'email' => 'admin@perizinan.test',
                'full_name' => 'Administrator',
                'username' => 'admin',
                'phone_number' => '081200000000',
                'role' => 'admin',
            ],
            [
                'email' => 'kamtib@perizinan.test',
                'full_name' => 'Admin KAMTIB',
                'username' => 'kamtib',
                'phone_number' => '081200000001',
                'role' => 'kamtib',
            ],
            [
                'email' => 'dok@perizinan.test',
                'full_name' => 'Petugas DOK',
                'username' => 'dok',
                'phone_number' => '081200000002',
                'role' => 'dok',
            ],
            [
                'email' => 'bk@perizinan.test',
                'full_name' => 'Petugas BK',
                'username' => 'bk',
                'phone_number' => '081200000003',
                'role' => 'bk',
            ],
        ];

        foreach ($users as $data) {$user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'full_name' => $data['full_name'],
                    'username' => $data['username'],
                    'phone_number' => $data['phone_number'],
                    'email_verified_at' => now(),
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ]
            );

            $user->syncRoles([$data['role']]);
        }
    }
}