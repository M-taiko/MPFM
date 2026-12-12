<?php

namespace Tests\Feature;

use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\Tower;
use App\Models\User;
use App\Models\WellTest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MpfmTestPrintReportTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole(Role::findOrCreate($role, 'web'));

        return $u;
    }

    private function mpfm(User $author, array $over = []): MPFMTest
    {
        $f = OilField::create(['name' => 'Umm Field', 'code' => 'UF']);
        $t = Tower::create(['name' => 'UM-101', 'code' => 'UM101', 'oil_field_id' => $f->id]);
        $w = OilString::create(['name' => 'UM-101/1', 'code' => 'UM1011', 'tower_id' => $t->id]);

        return MPFMTest::create($over + ['user_id' => $author->id, 'oil_field_id' => $f->id, 'tower_id' => $t->id, 'oil_string_id' => $w->id, 'test_date' => '2026-12-03', 'shift' => 'morning', 'status' => 'approved',
            'oil_rate' => 1760.62, 'gas_rate' => 7.02, 'gor' => 3995.85, 'bsw' => 12.5, 'gvf' => 89.5]);
    }

    public function test_report_prints_for_a_test_without_a_stored_log(): void
    {
        $sup = $this->user('mpfm_supervisor');
        $test = $this->mpfm($sup, ['approved_by_department_at' => now()->subDay(), 'department_supervisor_id' => $sup->id, 'supervisor_remarks' => 'Within expected range', 'notes' => 'Choke 32/64']);

        $this->actingAs($sup)->get(route('mpfm_tests.print', $test->id))->assertOk()
            ->assertSee('MPFM Well Test Report')->assertSee('MPFM-'.str_pad((string) $test->id, 5, '0', STR_PAD_LEFT))
            ->assertSee('Umm Field')->assertSee('UM-101/1')->assertSee('1,760.62')->assertSee('3,996')
            ->assertSee('Review &amp; approval', false)->assertSee('Within expected range')->assertSee('Choke 32/64')->assertSee($sup->name)
            ->assertSee('Print / Save as PDF')->assertSee(route('mpfm_tests.show', $test->id), false);
        $this->assertSame(0, WellTest::count(), 'printing must not create a stored well test');
    }

    public function test_report_uses_the_stored_log_when_there_is_one_and_shows_rejections(): void
    {
        $sup = $this->user('mpfm_supervisor');
        $wt = WellTest::create(['client' => 'Client', 'field' => 'Umm Field', 'well' => 'UM-101/1', 'filename' => 'log-450.txt', 'test_date' => '2026-12-03', 'test_type' => 'production',
            'calculated_metrics' => ['oil_rate' => 2222.5, 'gas_rate' => 3.3, 'water_rate' => 100, 'gor' => 1500, 'bsw' => 4, 'avg_pressure' => 215.5, 'min_pressure' => 200, 'max_pressure' => 230],
            'test_data' => ['columns' => ['Date & Time', 'qo_sc[STB/d]', 'PIN[psia]'], 'rows' => [['Date & Time' => '2026-12-03 08:00:00', 'qo_sc[STB/d]' => 2200, 'PIN[psia]' => 210], ['Date & Time' => '2026-12-03 08:01:00', 'qo_sc[STB/d]' => 2240, 'PIN[psia]' => 220]]]]);
        $test = $this->mpfm($sup, ['well_test_id' => $wt->id, 'status' => 'rejected', 'rejected_at' => now(), 'rejected_by_user_id' => $sup->id, 'rejected_by_role' => 'department_supervisor', 'rejected_reason' => 'Unstable flow', 'rejected_details' => 'Re-run after choke change']);

        $this->actingAs($sup)->get(route('mpfm_tests.print', $test->id))->assertOk()
            ->assertSee('2,222.5')->assertSee('log-450.txt')->assertSee('Rejection reason')->assertSee('Unstable flow')->assertSee('Re-run after choke change')->assertSee('Test curves');
    }

    public function test_report_is_protected_like_the_test_page_and_the_page_links_to_it(): void
    {
        $author = $this->user('mpfm_operator');
        $test = $this->mpfm($author);
        $this->get(route('mpfm_tests.print', $test->id))->assertRedirect(route('login'));
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('mpfm_tests.print', $test->id))->assertForbidden();

        $sup = $this->user('mpfm_supervisor');
        $this->actingAs($sup)->get(route('mpfm_tests.show', $test->id))->assertOk()->assertSee('Print report')->assertSee(route('mpfm_tests.print', $test->id), false);
    }
}
