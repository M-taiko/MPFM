<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Every environment (a fresh server included) gets the essentials, in this order:
     *   1. departments          2. roles & permissions          3. the two all-permission admin accounts
     *
     * Local / testing machines additionally get the demo accounts and presentation data. Those seeders refuse to
     * run elsewhere, so nothing fake can reach a real server.
     *
     *   php artisan migrate:fresh --seed          (local)
     *   php artisan migrate --force && php artisan db:seed --force      (server)
     */
    public function run(): void
    {
        $this->command?->info('Starting database seeding...');

        $this->command?->info('Departments...');
        $this->call(DepartmentSeeder::class);

        $this->command?->info('Roles and permissions...');
        $this->call(RolePermissionSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->command?->info('Demo accounts and presentation data (local only)...');
            $this->call(UserSeeder::class);
            $this->call(DemoDataSeeder::class);
            $this->call(DemoRoleAccountsSeeder::class);
            $this->call(StimulationDemoSeeder::class);
        }

        // Last, so no demo seeder can change these accounts' roles or passwords.
        $this->command?->info('Admin accounts...');
        $this->call(AdminUsersSeeder::class);

        $this->command?->info('Database seeding completed successfully!');
    }
}
