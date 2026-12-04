<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            PermissionsSeeder::class,
            CoreAccessSeeder::class,
            BdClassesSeeder::class,
            StudyGroupsSeeder::class,
            BdSecondarySubjectsSeeder::class,
            GradingSeeder::class,
            SchoolSettingsSeeder::class,
        ]);

        // শুধু লোকাল ডেভেলপমেন্টের জন্য। লাইভে কখনো এই পাসওয়ার্ড রাখবেন না।
        if (app()->environment('local')) {
            $admin = User::firstOrCreate(
                ['email' => 'admin@school.test'],
                ['name' => 'Super Admin', 'password' => 'ChangeMe123!', 'is_active' => true]
            );
            $admin->syncRoles(['super_admin']);
        }
    }
}
