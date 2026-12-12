<?php

namespace Tests\Feature;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\TestVessel;
use App\Models\TestVesselTest;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TvTestReviewAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create()->assignRole(Role::findOrCreate('super_admin', 'web'));
    }

    private function submittedReport(User $author): TestVesselTest
    {
        $f = OilField::create(['name' => 'F', 'code' => 'F']);
        $t = Tower::create(['name' => 'T', 'code' => 'T', 'oil_field_id' => $f->id]);
        $w = OilString::create(['name' => 'W', 'code' => 'W', 'tower_id' => $t->id]);
        $v = TestVessel::create(['name' => 'Unit', 'code' => 'U', 'status' => 'active']);

        return TestVesselTest::forceCreate(['test_vessel_id' => $v->id, 'user_id' => $author->id, 'oil_field_id' => $f->id, 'tower_id' => $t->id, 'oil_string_id' => $w->id, 'test_date' => '2026-12-03', 'shift' => 'morning',
            'oil_rate' => 100, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 200, 'temperature' => 80, 'status' => 'submitted']);
    }

    public function test_a_report_cannot_be_approved_by_its_own_author_and_the_page_says_why(): void
    {
        $author = $this->admin();
        $report = $this->submittedReport($author);

        $this->actingAs($author)->post(route('tv_tests.approve', $report))->assertForbidden()
            ->assertSee('An independent reviewer must review this report.')->assertSee('Access is restricted');
        $this->assertSame('submitted', $report->fresh()->status);

        $other = $this->admin();
        $this->actingAs($other)->post(route('tv_tests.approve', $report))->assertRedirect();
        $this->assertSame('approved', $report->fresh()->status);
        $this->assertSame($other->id, $report->fresh()->reviewed_by_user_id);
    }

    public function test_a_plain_permission_denial_keeps_the_friendly_default_text(): void
    {
        $stranger = User::factory()->create();
        $report = $this->submittedReport($this->admin());
        $this->actingAs($stranger)->post(route('tv_tests.approve', $report))->assertForbidden()->assertSee('Your account does not have permission for this action.');
    }
}
