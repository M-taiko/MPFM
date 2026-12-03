<?php

namespace Tests\Feature;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\TestVessel;
use App\Models\TestVesselTest;
use App\Models\Tower;
use App\Models\TVTestRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LiveWellTestReadingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));
        if (in_array($role, ['operator', 'mpfm_operator'])) {
            $user->givePermissionTo(Permission::findOrCreate('record_live_well_tests', 'web'));
        }

        return $user;
    }

    private function fixture(): array
    {
        $code = 'LIVE-'.Str::uuid();
        $field = OilField::create(['name' => 'Live field', 'code' => $code, 'status' => 'active']);
        $tower = Tower::create(['oil_field_id' => $field->id, 'name' => 'Live site', 'code' => $code, 'tower_type' => 'wellhead_tower', 'status' => 'active']);
        $string = OilString::create(['tower_id' => $tower->id, 'name' => 'Live well', 'code' => $code, 'status' => 'active']);
        $vessel = TestVessel::create(['oil_field_id' => $field->id, 'name' => 'Live unit', 'code' => $code, 'status' => 'active']);
        $request = TVTestRequest::create(['test_vessel_id' => $vessel->id, 'oil_field_id' => $field->id, 'tower_id' => $tower->id, 'requested_by_user_id' => User::factory()->create()->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'open']);
        $well = $request->wells()->create(['oil_string_id' => $string->id, 'status' => 'pending']);

        return [$request, $well];
    }

    private function payload(int $count = 1): array
    {
        return ['batch_id' => (string) Str::uuid(), 'source' => $count > 1 ? 'excel' : 'manual', 'readings' => array_fill(0, $count, [
            'recorded_at' => '2026-12-01 10:30:00', 'oil_rate' => 1200.25, 'gas_rate' => 1.2, 'water_cut' => 0, 'pressure' => 300, 'temperature' => 110, 'gor' => null, 'notes' => 'Saved reading',
        ])];
    }

    private function storeUrl($request, $well): string
    {
        return route('tv_test_requests.readings.store', [$request, $well]);
    }

    private function feedUrl($request): string
    {
        return route('tv_test_requests.readings', $request);
    }

    public function test_saved_readings_are_visible_to_dsl_before_final_report(): void
    {
        [$request,$well] = $this->fixture();
        $operator = $this->actor('operator');
        $payload = $this->payload();
        $before = TestVesselTest::count();
        $this->actingAs($operator)->postJson($this->storeUrl($request, $well), $payload)->assertCreated()->assertJsonPath('saved', 1);
        $this->assertSame('in_progress', $request->fresh()->status);
        $this->assertSame('in_progress', $well->fresh()->status);
        $this->assertSame($operator->id, $well->fresh()->started_by_user_id);
        $row = $request->readings()->firstOrFail();
        $this->assertSame('2026-12-01 06:30:00', $row->recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame($before, TestVesselTest::count());
        $dsl = $this->actor('dsl');
        $this->actingAs($dsl)->getJson($this->feedUrl($request))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('readings.0.operator', $operator->name)->assertJsonPath('readings.0.recorded_at', '2026-12-01 10:30:00');
        $this->get(route('tv_test_requests.live', $request))->assertOk()->assertSee('Office monitoring')->assertDontSee('id="entry-panel"', false);
        $this->get(route('tv_test_requests.index'))->assertRedirect(route('well_testing.index'));
        $this->get(route('well_testing.index'))->assertOk()->assertSee('Tests & requests', false);
        $this->get(route('tv_test_requests.show', $request))->assertOk();
        $this->postJson($this->storeUrl($request, $well), $this->payload())->assertForbidden();
    }

    public function test_operator_form_and_legacy_start_are_read_only_until_save(): void
    {
        [$request,$well] = $this->fixture();
        $this->actingAs($this->actor('mpfm_operator'));
        $this->get(route('tv_test_requests.live', $request))->assertOk()->assertSee('Paste from Excel')->assertSee('id="save-readings"', false)->assertDontSee('type="file"', false);
        $this->get(route('tv_test_requests.start_test', [$request, $well]))->assertRedirect(route('tv_test_requests.live', ['tvTestRequest' => $request->id, 'well' => $well->id]));
        $this->assertSame('pending', $well->fresh()->status);
        $this->assertNull($well->fresh()->started_at);
    }

    public function test_batch_is_atomic_and_retries_are_idempotent(): void
    {
        [$request,$well] = $this->fixture();
        $operator = $this->actor('operator');
        $this->actingAs($operator);
        $payload = $this->payload(3);
        $invalid = $payload;
        $invalid['readings'][1]['water_cut'] = 101;
        $this->postJson($this->storeUrl($request, $well), $invalid)->assertUnprocessable()->assertJsonValidationErrors('readings.1.water_cut');
        $this->assertSame(0, $request->readings()->count());
        $this->assertSame('pending', $well->fresh()->status);
        $this->postJson($this->storeUrl($request, $well), $payload)->assertCreated();
        $this->postJson($this->storeUrl($request, $well), $payload)->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(3, $request->readings()->count());
        $changed = $payload;
        $changed['readings'][0]['oil_rate'] = 1;
        $this->postJson($this->storeUrl($request, $well), $changed)->assertConflict();
        $this->actingAs($this->actor('operator'))->postJson($this->storeUrl($request, $well), $payload)->assertConflict();
        $request->update(['status' => 'completed']);
        $this->actingAs($operator)->postJson($this->storeUrl($request, $well), $payload)->assertOk()->assertJsonPath('replayed', true);
    }

    public function test_permissions_and_request_well_boundaries_are_enforced(): void
    {
        [$request,$well] = $this->fixture();
        [$other,$otherWell] = $this->fixture();
        $this->getJson($this->feedUrl($request))->assertUnauthorized();
        $unprivileged = User::factory()->create();
        $this->actingAs($unprivileged)->getJson($this->feedUrl($request))->assertForbidden();
        $this->postJson($this->storeUrl($request, $well), $this->payload())->assertForbidden();
        $this->actingAs($this->actor('operator'))->postJson($this->storeUrl($request, $otherWell), $this->payload())->assertNotFound();
        $this->assertSame(0, $request->readings()->count());
        $this->assertSame(0, $other->readings()->count());
        $unprivileged->givePermissionTo(Permission::findOrCreate('view_live_well_tests', 'web'));
        $this->actingAs($unprivileged->fresh())->getJson($this->feedUrl($request))->assertOk();
        $this->postJson($this->storeUrl($request, $well), $this->payload())->assertForbidden();
    }

    public function test_closed_requests_and_reviewed_wells_reject_new_readings(): void
    {
        [$request,$well] = $this->fixture();
        $this->actingAs($this->actor('operator'));
        foreach (['completed', 'cancelled'] as $status) {
            $request->update(['status' => $status]);
            $this->postJson($this->storeUrl($request, $well), $this->payload())->assertUnprocessable();
        }
        $request->update(['status' => 'open']);
        foreach (['submitted', 'approved'] as $status) {
            $well->update(['status' => $status]);
            $this->postJson($this->storeUrl($request, $well), $this->payload())->assertUnprocessable();
        }
        $this->assertSame(0, $request->readings()->count());
    }

    public function test_feed_cursors_history_pagination_and_late_measurements(): void
    {
        [$request,$well] = $this->fixture();
        $this->actingAs($this->actor('operator'));
        $this->postJson($this->storeUrl($request, $well), $this->payload(205))->assertCreated();
        $feed = $this->getJson($this->feedUrl($request))->assertOk()->assertJsonCount(200, 'readings')->assertJsonPath('has_more', true)->json();
        $this->getJson($this->feedUrl($request).'?before='.$feed['readings'][0]['id'])->assertOk()->assertJsonCount(5, 'readings')->assertJsonPath('has_more', false);
        $this->getJson($this->feedUrl($request).'?after='.$feed['cursor'])->assertOk()->assertJsonCount(0, 'readings');
        $late = $this->payload();
        $late['readings'][0]['recorded_at'] = '2026-11-30 10:00:00';
        $this->postJson($this->storeUrl($request, $well), $late)->assertCreated();
        $this->getJson($this->feedUrl($request).'?after='.$feed['cursor'])->assertOk()->assertJsonCount(1, 'readings')->assertJsonPath('readings.0.recorded_at', '2026-11-30 10:00:00');
        $this->getJson($this->feedUrl($request).'?after=0')->assertOk()->assertJsonCount(200, 'readings')->assertJsonPath('has_more', true);
    }

    public function test_reader_roles_cannot_record_and_permission_grants_can_record(): void
    {
        [$request,$well] = $this->fixture();
        foreach (['dsl', 'hq_supervisor', 'head_office', 'job_officer'] as $role) {
            $this->actingAs($this->actor($role))->getJson($this->feedUrl($request))->assertOk();
            $this->postJson($this->storeUrl($request, $well), $this->payload())->assertForbidden();
        }
        $writer = User::factory()->create();
        $writer->givePermissionTo(Permission::findOrCreate('record_live_well_tests', 'web'));
        $this->actingAs($writer->fresh())->postJson($this->storeUrl($request, $well), $this->payload())->assertCreated();
        $this->getJson($this->feedUrl($request))->assertOk();
    }

    public function test_operator_can_prepare_and_submit_the_final_report_after_live_readings(): void
    {
        [$request,$well] = $this->fixture();
        $operator = $this->actor('operator');
        $this->actingAs($operator);
        $this->postJson($this->storeUrl($request, $well), $this->payload())->assertCreated();
        $started = $well->fresh()->started_at;
        $data = ['test_vessel_id' => $request->test_vessel_id, 'oil_field_id' => $request->oil_field_id, 'tower_id' => $request->tower_id, 'oil_string_id' => $well->oil_string_id, 'tv_test_request_well_id' => $well->id, 'test_date' => '2026-12-01', 'shift' => 'morning', 'status' => 'draft', 'oil_rate' => 1200, 'gas_rate' => 1, 'water_cut' => 10, 'pressure' => 300, 'temperature' => 110];
        $this->get(route('tv_tests.create', $data))->assertOk();
        $this->postJson(route('tv_tests.store'), array_merge($data, ['status' => 'approved']))->assertUnprocessable();
        $this->post(route('tv_tests.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $well->refresh();
        $report = $well->testVesselTest;
        $this->assertNotNull($report);
        $this->assertTrue($started->equalTo($well->started_at));
        $this->get(route('tv_tests.show', $report))->assertOk();
        $this->post(route('tv_tests.submit', $report))->assertRedirect();
        $this->assertSame('submitted', $well->fresh()->status);
        $this->putJson(route('tv_tests.update', $report), $data)->assertForbidden();
        $this->deleteJson(route('tv_tests.destroy', $report))->assertForbidden();
        $report->update(['status' => 'approved']);
        $this->postJson(route('tv_tests.submit', $report))->assertForbidden();
        $this->postJson($this->storeUrl($request, $well), $this->payload())->assertUnprocessable();
        $this->assertSame(1, $request->readings()->count());
    }

    public function test_invalid_dates_and_extra_fields_are_rejected_without_writes(): void
    {
        [$request,$well] = $this->fixture();
        $this->actingAs($this->actor('operator'));
        $payload = $this->payload();
        $payload['readings'][0]['recorded_at'] = '2026-02-30 10:30:00';
        $this->postJson($this->storeUrl($request, $well), $payload)->assertUnprocessable();
        $payload = $this->payload();
        $payload['readings'][0]['user_id'] = 999;
        $this->postJson($this->storeUrl($request, $well), $payload)->assertUnprocessable();
        $payload = $this->payload();
        $payload['readings'][0]['oil_rate'] = 1.234;
        $this->postJson($this->storeUrl($request, $well), $payload)->assertUnprocessable();
        $this->assertSame(0, $request->readings()->count());
    }
}
