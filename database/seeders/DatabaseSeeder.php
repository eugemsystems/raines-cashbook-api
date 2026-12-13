<?php

namespace Database\Seeders;

use App\Models\User;
use App\UserStatus;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PermissionSeeder::class);
        $this->call(RoleSeeder::class);
        $this->call(BusinessTaxonomySeeder::class);
        $this->call(ProductContentSeeder::class);

        // Created directly, not with User::factory(): the factory needs Faker, which production installs without.
        $admin = User::forceCreate([
            'name' => 'Super Admin',
            'email' => 'admin@eugemai.com',
            'password' => 'Str@wberry14',
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('super-admin');
    }
}
