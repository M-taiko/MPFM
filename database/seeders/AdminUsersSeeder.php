<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The two accounts that hold every permission. Safe in ANY environment (production included) and safe to run
 * again: it creates the accounts if missing and otherwise resets their name, password and roles to what is below.
 *
 *   php artisan db:seed --class=AdminUsersSeeder
 *
 * Both accounts use the password 123456789 — change it from the profile page after the first login on a real server.
 */
class AdminUsersSeeder extends Seeder
{
    public const PASSWORD = '123456789';

    public const ACCOUNTS = [
        'test@Smartoilfield.com' => 'Test User',
        'donia.a5ra2019@gmail.com' => 'Donia',
    ];

    public function run(): void
    {
        // super_admin is the strict-admin role (Gate::before lets it through every check); it also carries every
        // permission explicitly so code that calls hasPermissionTo() directly agrees. "admin" is kept alongside it
        // for the places that still look for that role name.
        foreach (['super_admin', 'admin'] as $name) {
            Role::findOrCreate($name, 'web')->syncPermissions(Permission::where('guard_name', 'web')->get());
        }

        foreach (self::ACCOUNTS as $email => $name) {
            $user = User::firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => $user->email_verified_at ?? now(),
                'remember_token' => null,
            ])->save();
            $user->syncRoles(['super_admin', 'admin']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->info('Admin accounts ready (all permissions): '.implode(', ', array_keys(self::ACCOUNTS)).' / '.self::PASSWORD);
    }
}
