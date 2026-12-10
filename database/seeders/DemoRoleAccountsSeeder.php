<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DemoRoleAccountsSeeder extends Seeder
{
    public const PASSWORD = '123456789';
    public const SUPER_ADMIN_EMAIL = 'donia.a5ra2019@gmail.com';
    public const JOBS = ['department_admin', 'supervisor', 'operator', 'assistant_operator', 'helper', 'coordinator'];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo account seeders are disabled outside local/testing.');
        }

        DB::transaction(function () {
            $department = Department::firstOrCreate(['code' => 'WELL_TESTING'], ['name' => 'Well Testing', 'is_active' => true]);
            $role = Role::findOrCreate('super_admin', 'web');
            $admin = User::firstOrNew(['email' => self::SUPER_ADMIN_EMAIL]);
            $admin->forceFill(['name' => $admin->name ?: 'Donia', 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => $admin->email_verified_at ?? now(), 'remember_token' => null])->save();
            $admin->syncRoles([$role]);

            foreach (self::JOBS as $job) {
                $user = User::firstOrNew(['email' => 'demo.wt.'.$job.'@example.invalid']);
                $user->forceFill(['name' => 'Demo WT '.ucwords(str_replace('_', ' ', $job)), 'department_id' => $department->id, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now(), 'remember_token' => null])->save();
                // Department jobs are scoped appointments, never global administrator roles.
                $user->syncRoles([]);
                DepartmentAppointment::updateOrCreate(['user_id' => $user->id, 'department_id' => $department->id], ['job' => $job]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->info('Seven demo logins are ready: Super Admin and six Well Testing department jobs.');
    }
}
