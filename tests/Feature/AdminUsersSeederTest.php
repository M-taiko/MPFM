<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Database\Seeders\AdminUsersSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoRoleAccountsSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\StimulationDemoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminUsersSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Run a seeder the way `db:seed --force` does on a server (no console prompt, no output). */
    private function seedNow(string $seeder): void
    {
        $this->app->make($seeder)->setContainer($this->app)->run();
    }

    private function asServer(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_both_accounts_hold_every_permission_and_reseeding_is_harmless(): void
    {
        $this->asServer();
        $this->seedNow(DatabaseSeeder::class);
        $before = User::whereIn('email', array_keys(AdminUsersSeeder::ACCOUNTS))->orderBy('email')->pluck('id', 'email')->all();
        $this->assertCount(2, $before);
        $this->seedNow(AdminUsersSeeder::class);
        $this->assertSame($before, User::whereIn('email', array_keys(AdminUsersSeeder::ACCOUNTS))->orderBy('email')->pluck('id', 'email')->all(), 'same rows, no duplicates');

        foreach (array_keys(AdminUsersSeeder::ACCOUNTS) as $email) {
            $u = User::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('123456789', $u->password), "$email password");
            $this->assertTrue($u->isStrictAdmin(), "$email strict admin");
            $this->assertEqualsCanonicalizing(['super_admin', 'admin'], $u->getRoleNames()->all());
            $this->assertSame(Permission::count(), $u->getAllPermissions()->count(), "$email holds every permission");
            $this->assertNotNull($u->email_verified_at);
        }
        $this->app['env'] = 'testing';   // CSRF is only skipped in the testing environment
        $this->post('/login', ['email' => 'donia.a5ra2019@gmail.com', 'password' => '123456789'])->assertRedirect();
        $this->assertAuthenticatedAs(User::where('email', 'donia.a5ra2019@gmail.com')->first());
    }

    public function test_the_database_seeder_works_on_a_server_and_creates_no_demo_data(): void
    {
        $this->asServer();
        $this->seedNow(DatabaseSeeder::class);
        $this->seedNow(DatabaseSeeder::class);   // running it twice is fine

        $this->assertSame(['donia.a5ra2019@gmail.com', 'test@Smartoilfield.com'], User::orderBy('email')->pluck('email')->all(), 'only the two admin accounts');
        $this->assertSame(1, Department::where('code', 'STIMULATION')->count());
        $this->assertGreaterThan(0, Permission::count());
    }

    public function test_the_demo_seeders_still_refuse_to_run_on_a_server(): void
    {
        $this->asServer();
        foreach ([StimulationDemoSeeder::class, UserSeeder::class, DemoRoleAccountsSeeder::class] as $seeder) {
            try {
                $this->seedNow($seeder);
                $this->fail("$seeder must refuse outside local/testing");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('disabled outside local/testing', $e->getMessage());
            }
        }
        $this->assertSame(0, User::count());
    }

    public function test_demo_seeders_never_downgrade_the_admin_accounts(): void
    {
        // the local order of DatabaseSeeder, minus the presentation data that needs MySQL
        foreach ([DepartmentSeeder::class, RolePermissionSeeder::class, UserSeeder::class, DemoRoleAccountsSeeder::class, StimulationDemoSeeder::class, AdminUsersSeeder::class] as $seeder) {
            $this->seedNow($seeder);
        }
        $this->assertTrue(User::where('email', 'demo.stim.operator@example.invalid')->exists());
        foreach (array_keys(AdminUsersSeeder::ACCOUNTS) as $email) {
            $this->assertEqualsCanonicalizing(['super_admin', 'admin'], User::where('email', $email)->firstOrFail()->getRoleNames()->all(), $email);
        }
    }
}
