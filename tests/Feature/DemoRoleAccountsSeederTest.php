<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoRoleAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoRoleAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_repeatable_and_provisions_scoped_logins(): void
    {
        $unrelated = User::factory()->create();
        $originalHash = $unrelated->password;
        $this->seed(DemoRoleAccountsSeeder::class);
        $ids = User::where('email', 'like', 'demo.wt.%@example.invalid')->orderBy('email')->pluck('id')->all();
        $this->seed(DemoRoleAccountsSeeder::class);
        $this->assertCount(6, $ids);
        $this->assertSame($ids, User::where('email', 'like', 'demo.wt.%@example.invalid')->orderBy('email')->pluck('id')->all());
        $admin = User::where('email', DemoRoleAccountsSeeder::SUPER_ADMIN_EMAIL)->firstOrFail();
        $this->assertTrue($admin->isStrictAdmin());
        $this->assertTrue($admin->roles->contains('name', 'super_admin'));
        $this->assertTrue(Hash::check('123456789', $admin->password));
        foreach (DemoRoleAccountsSeeder::JOBS as $job) {
            $user = User::where('email', 'demo.wt.'.$job.'@example.invalid')->firstOrFail();
            $this->assertTrue(Hash::check('123456789', $user->password));
            $this->assertFalse($user->isStrictAdmin());
            $this->assertTrue($user->appointments()->where('department_id', $user->department_id)->where('job', $job)->exists());
        }
        $this->assertSame($originalHash, $unrelated->fresh()->password);
        $coordinator = User::where('email', 'demo.wt.coordinator@example.invalid')->firstOrFail();
        $this->assertTrue(app(\App\Services\CoordinationAccess::class)->coordinates($coordinator, $coordinator->department_id));
        $this->post('/login', ['email' => $coordinator->email, 'password' => '123456789'])->assertRedirect();
        $this->assertAuthenticatedAs($coordinator);
    }

    public function test_demo_seeder_cannot_reset_accounts_in_production(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('disabled outside local/testing');
        (new DemoRoleAccountsSeeder)->run();
    }
}
