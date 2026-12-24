<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionRoleSeeder::class,
            MasterDataSeeder::class,
            UserSeeder::class,
            // SantriSeeder::class,
        ]);
    }
}