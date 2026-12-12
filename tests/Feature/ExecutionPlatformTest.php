<?php

namespace Tests\Feature;

use App\Domains\Task\Models\Task;
use App\Enums\TaskState;
use App\Jobs\ProcessLogImport;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\EquipmentCertificate;
use App\Models\LogImport;
use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationReservation;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\User;
use App\Models\WellIntegrityAnnulus;
use App\Models\WellIntegrityAnnulusReading;
use App\Models\WellTest;
use App\Services\Integrity\IntegrityReadModel;
use App\Services\MPFMParsingService;
use App\Services\MPFMReview;
use App\Services\OperationsBooking;
use App\Services\ReportHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ExecutionPlatformTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'mpfm_supervisor'): User
    {
        $u = User::factory()->create();
        $u->assignRole(Role::findOrCreate($role, 'web'));

        return $u;
    }

    private function assets(User $owner): array
    {
        $f = OilField::create(['name' => 'Import field', 'code' => 'IMP']);
        $t = Tower::create(['name' => 'Import tower', 'code' => 'IMP', 'oil_field_id' => $f->id]);
        $w = OilString::create(['name' => 'Import well', 'code' => 'IMP', 'tower_id' => $t->id]);
        $e = TestVessel::create(['name' => 'Test equipment', 'code' => 'IMP', 'oil_field_id' => $f->id, 'status' => 'active']);

        return [$f, $t, $w, $e];
    }

    private function queuedImport(User $user): LogImport
    {
        [$f,$t,$w] = $this->assets($user);
        Queue::fake();
        Storage::fake('test_logs');
        $raw = "Date & Time\tqo_sc[STB/d]\tqg_sc[MMScf/d]\tqw_sc[STB/d]\tpl[psia]\ttl[F]\n2026-12-02 08:00:00\t100\t1\t25\t200\t80\n2026-12-02 08:01:00\t102\t1.1\t26\t201\t81\n";
        $this->actingAs($user)->post('/process-log', ['logfile' => UploadedFile::fake()->createWithContent('sample.vxlog', $raw), 'client' => 'Demo client', 'field' => $f->name, 'well' => $w->name, 'operator' => $user->name, 'test_date' => '2026-12-02', 'wellhead_tower' => $t->name, 'wellhead_string' => $w->name])->assertRedirect();
        $import = LogImport::firstOrFail();
        Queue::assertPushed(ProcessLogImport::class, fn ($job) => $job->importId === $import->id);

        return $import;
    }

    public function test_log_upload_is_private_queued_and_other_accounts_cannot_poll_or_retry(): void
    {
        $owner = $this->user();
        $import = $this->queuedImport($owner);
        $this->assertSame('queued', $import->status);
        Storage::disk('test_logs')->assertExists($import->path);
        $this->actingAs($this->user())->getJson(route('imports.status', $import))->assertForbidden();
        $this->post(route('imports.retry', $import))->assertForbidden();
    }

    private function uploadReal(User $user, bool $fakeQueue = false): LogImport
    {
        [$f, $t, $w] = $this->assets($user);
        Storage::fake('test_logs');
        if ($fakeQueue) {
            Queue::fake();
        }
        $raw = "Date & Time\tqo_sc[STB/d]\tqg_sc[MMScf/d]\tqw_sc[STB/d]\tpl[psia]\ttl[F]\n2026-12-02 08:00:00\t100\t1\t25\t200\t80\n2026-12-02 08:01:00\t102\t1.1\t26\t201\t81\n";
        $this->actingAs($user)->post('/process-log', ['logfile' => UploadedFile::fake()->createWithContent('sample.vxlog', $raw), 'client' => 'Demo client', 'field' => $f->name, 'well' => $w->name, 'operator' => $user->name, 'test_date' => '2026-12-02']);

        return LogImport::firstOrFail();
    }

    public function test_upload_is_parsed_straight_away_so_no_queue_worker_is_needed(): void
    {
        $owner = $this->user();
        $import = $this->uploadReal($owner);   // no Queue::fake and no worker: the preview must already be ready
        $this->assertSame('completed', $import->status);
        $this->getJson(route('imports.status', $import))->assertOk()->assertJson(['status' => 'completed'])->assertJsonPath('preview_url', route('imports.preview', $import));
        $this->get(route('imports.preview', $import))->assertOk()->assertSee('Test results');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('jobs')->count(), 'nothing is left waiting in the queue');
    }

    public function test_a_bad_log_fails_with_a_message_instead_of_hanging_and_can_be_retried(): void
    {
        $owner = $this->user();
        [$f, $t, $w] = $this->assets($owner);
        Storage::fake('test_logs');
        $this->actingAs($owner)->post('/process-log', ['logfile' => UploadedFile::fake()->createWithContent('empty.vxlog', "nothing useful here\n"), 'client' => 'C', 'field' => $f->name, 'well' => $w->name, 'operator' => $owner->name, 'test_date' => '2026-12-02'])->assertRedirect();
        $import = LogImport::firstOrFail();
        $this->assertSame('failed', $import->status);
        $this->assertNotEmpty($import->error);
        $this->getJson(route('imports.status', $import))->assertOk()->assertJson(['status' => 'failed']);
    }

    public function test_queue_mode_still_queues_and_a_stuck_import_is_processed_by_the_status_poll(): void
    {
        config(['mpfm.import_sync' => false, 'queue.default' => 'database']);   // the test suite defaults to the sync queue
        $owner = $this->user();
        $import = $this->uploadReal($owner);                              // real database queue, no worker running
        $this->assertSame('queued', $import->status);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('jobs')->where('queue', 'imports')->count());
        $this->getJson(route('imports.status', $import))->assertJson(['status' => 'queued']);   // young: leave it to the worker
        $import->forceFill(['created_at' => now()->subMinute()])->save();
        $this->getJson(route('imports.status', $import))->assertOk()->assertJson(['status' => 'completed']);   // worker never came: done inline
    }

    public function test_worker_builds_preview_and_commit_uses_server_payload_and_is_idempotent(): void
    {
        $owner = $this->user();
        $import = $this->queuedImport($owner);
        app()->call([new ProcessLogImport($import->id), 'handle']);
        $import->refresh();
        $this->assertSame('completed', $import->status);
        $this->get(route('imports.preview', $import))->assertOk()->assertSee('Test results');
        $payload = ['summary' => '{"client":"FORGED"}', 'averages' => '{}', 'parsed_data' => '{}', 'filename' => 'forged.txt', 'temp_file_path' => $import->path];
        $this->post(route('tests.store'), $payload)->assertRedirect();
        $this->assertSame(1, WellTest::count());
        $saved = WellTest::firstOrFail();
        $this->assertSame('Demo client', $saved->client);
        $this->assertCount(2, $saved->test_data['rows']);
        $this->post(route('tests.store'), $payload)->assertRedirect();
        $this->assertSame(1, WellTest::count());
        $this->assertSame(1, MPFMTest::count());
        $this->assertEqualsWithDelta(10396.0396, MPFMTest::firstOrFail()->gor, 0.001);
        $this->assertEquals(200.5, MPFMTest::firstOrFail()->pressure);
    }

    public function test_changed_stored_log_is_not_processed(): void
    {
        $owner = $this->user();
        $import = $this->queuedImport($owner);
        Storage::disk('test_logs')->put($import->path, 'changed');
        $this->expectException(\RuntimeException::class);
        app()->call([new ProcessLogImport($import->id), 'handle']);
    }

    public function test_public_log_privatization_verifies_and_removes_public_copy(): void
    {
        Storage::fake('public');
        Storage::fake('test_logs');
        Storage::disk('public')->put('logs/example.log', 'sensitive sample');
        $this->artisan('logs:privatize')->assertSuccessful();
        Storage::disk('public')->assertMissing('logs/example.log');
        $this->assertSame('sensitive sample', Storage::disk('test_logs')->get('logs/example.log'));
    }

    public function test_bookings_require_current_calibration_and_prevent_overlap(): void
    {
        $admin = $this->user('admin');
        [,,$well,$equipment] = $this->assets($admin);
        $dept = Department::where('code', 'MPFM')->firstOrFail();
        $operator = $this->user('mpfm_operator');
        $team = OperationTeam::create(['name' => 'MPFM team', 'department_id' => $dept->id, 'supervisor_id' => $admin->id]);
        $team->members()->create(['user_id' => $operator->id, 'job' => 'operator', 'capabilities' => ['view', 'record']]);
        EquipmentCertificate::create(['test_vessel_id' => $equipment->id, 'user_id' => $admin->id, 'reference' => 'CERT', 'issued_on' => today()->subDay(), 'expires_on' => today()->addDays(90)]);
        $data = ['title' => 'Morning shift', 'department_id' => $dept->id, 'operator_id' => $operator->id, 'test_vessel_id' => $equipment->id, 'starts_at' => now()->addDay()->startOfDay()->addHours(8)->format('Y-m-d H:i:s'), 'ends_at' => now()->addDay()->startOfDay()->addHours(12)->format('Y-m-d H:i:s')];
        app(OperationsBooking::class)->reserve($admin, $data);
        $this->assertSame(1, OperationReservation::count());
        $this->expectException(ValidationException::class);
        app(OperationsBooking::class)->reserve($admin, $data);
    }

    public function test_uncalibrated_equipment_and_cross_department_booking_are_rejected(): void
    {
        $admin = $this->user('admin');
        [,,$w,$equipment] = $this->assets($admin);
        $dept = Department::where('code', 'MPFM')->firstOrFail();
        $this->actingAs($admin)->postJson(route('operations.reserve'), ['title' => 'Work', 'department_id' => $dept->id, 'test_vessel_id' => $equipment->id, 'starts_at' => now()->addDay()->format('Y-m-d H:i:s'), 'ends_at' => now()->addDays(2)->format('Y-m-d H:i:s')])->assertStatus(422);
        $this->actingAs($this->user('operator'))->postJson(route('operations.reserve'), ['title' => 'Work', 'department_id' => $dept->id, 'test_vessel_id' => $equipment->id, 'starts_at' => now()->addDay()->format('Y-m-d H:i:s'), 'ends_at' => now()->addDays(2)->format('Y-m-d H:i:s')])->assertForbidden();
    }

    public function test_review_cannot_skip_stages_or_self_approve_and_history_is_verifiable(): void
    {
        $author = $this->user('mpfm_operator');
        [$f,$t,$w] = $this->assets($author);
        $test = MPFMTest::create(['user_id' => $author->id, 'oil_field_id' => $f->id, 'tower_id' => $t->id, 'oil_string_id' => $w->id, 'test_date' => '2026-12-02', 'shift' => 'morning', 'status' => 'submitted']);
        $admin = $this->user('admin');
        try {
            app(MPFMReview::class)->decide($admin, $test, 'approved');
            $this->fail('Review skipped stages.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        foreach (['approved_by_department', 'approved_by_surveillance', 'approved'] as $decision) {
            app(MPFMReview::class)->decide($admin, $test, $decision, 'Checked');
        }
        $this->assertSame('approved', $test->fresh()->status);
        $rows = DB::table('report_revisions')->where('report_type', 'mpfm')->where('report_id', $test->id)->orderBy('revision')->get();
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertTrue(app(ReportHistory::class)->verify($row));
        }
    }

    public function test_operations_centre_and_calibration_form_render(): void
    {
        $this->actingAs($this->user('admin'))->get(route('operations.centre'))->assertOk()->assertSee('Resource calendar')->assertSee('Record calibration');
    }

    public function test_retest_creation_is_atomic_scoped_and_rejects_duplicate_requests(): void
    {
        $author = $this->user('mpfm_operator');
        [$f,$t,$w] = $this->assets($author);
        $test = MPFMTest::create(['user_id' => $author->id, 'oil_field_id' => $f->id, 'tower_id' => $t->id, 'oil_string_id' => $w->id, 'test_date' => '2026-12-02', 'shift' => 'morning', 'status' => 'approved']);
        $supervisor = $this->user();
        DepartmentAppointment::create(['user_id' => $supervisor->id, 'department_id' => Department::where('code', 'MPFM')->firstOrFail()->id, 'job' => 'supervisor']);
        $d = ['retest_reason' => 'data_inconsistency', 'retest_details' => 'Repeat after calibration check', 'expected_retest_date' => today()->addDays(2)->toDateString(), 'retest_priority' => 'normal'];
        $this->actingAs($author)->postJson(route('mpfm_tests.request_retest', $test), $d)->assertForbidden();
        $this->actingAs($supervisor)->post(route('mpfm_tests.request_retest', $test), $d)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('retest_requested', $test->fresh()->status);
        $task = Task::firstOrFail();
        $this->assertSame('MPFM', $task->department->code);
        $this->assertNull($task->monthly_plan_id);
        $this->assertEquals($test->id, $task->type_specific_data['original_test_id']);
        $this->postJson(route('mpfm_tests.request_retest', $test), $d)->assertStatus(409);
        $this->assertSame(1, Task::count());
    }

    public function test_health_page_is_admin_only(): void
    {
        $this->actingAs($this->user('operator'))->get(route('operations.health'))->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('operations.health'))->assertOk()->assertSee('Operations health');
    }

    public function test_booking_picker_includes_team_operators_without_department_appointments(): void
    {
        $admin = $this->user('admin');
        $operator = User::factory()->create(['name' => 'Available team operator']);
        $department = Department::where('code', 'WELL_TESTING')->firstOrFail();
        $team = OperationTeam::create(['name' => 'Booking team', 'supervisor_id' => $admin->id, 'department_id' => $department->id]);
        $team->members()->create(['user_id' => $operator->id, 'job' => 'operator', 'capabilities' => ['view', 'record']]);
        $this->actingAs($admin)->get(route('operations.centre'))->assertOk()->assertSee('Available team operator');
    }

    public function test_cached_integrity_alerts_render_on_the_main_dashboard(): void
    {
        $admin = $this->user('admin');
        [,,$well] = $this->assets($admin);
        $annulus = WellIntegrityAnnulus::create(['oil_string_id' => $well->id, 'name' => 'A', 'maasp' => 100]);
        WellIntegrityAnnulusReading::create(['oil_string_id' => $well->id, 'well_integrity_annulus_id' => $annulus->id, 'reading_date' => today(), 'pressure' => 110, 'fluid' => 'gas', 'created_by' => $admin->id]);
        $service = app(IntegrityReadModel::class);
        $service->refresh($well->id);
        $row = $service->row($well->fresh());
        $this->assertEquals(110, $row['a']['annuli'][0]['last']->pressure);
        $this->assertInstanceOf(Collection::class, $row['a']['envelopes']['primary']['els']);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Annulus pressure alerts');
    }

    public function test_import_parser_rejects_oversized_grids_before_building_all_rows(): void
    {
        $this->expectException(\RuntimeException::class);
        app(MPFMParsingService::class)->parseDynamicLog(["Date & Time\tqo_sc[STB/d]\tqg_sc[MMScf/d]\tpl[psia]", "2026-12-02 08:00:00\t100\t1\t200"], ['rows' => 10, 'columns' => 10, 'cells' => 2]);
    }

    public function test_role_free_mpfm_team_operator_can_view_own_reports_and_scoped_well_profile(): void
    {
        $admin = $this->user('admin');
        [$field,$tower,$well] = $this->assets($admin);
        $operator = User::factory()->create();
        $dept = Department::where('code', 'MPFM')->firstOrFail();
        $team = OperationTeam::create(['name' => 'MPFM crew', 'supervisor_id' => $admin->id, 'department_id' => $dept->id]);
        $team->members()->create(['user_id' => $operator->id, 'job' => 'operator', 'capabilities' => ['view', 'record']]);
        $base = ['oil_field_id' => $field->id, 'tower_id' => $tower->id, 'oil_string_id' => $well->id, 'test_date' => '2026-12-02', 'shift' => 'morning', 'status' => 'approved', 'oil_rate' => 123.45];
        $own = MPFMTest::create($base + ['user_id' => $operator->id]);
        $other = MPFMTest::create($base + ['user_id' => $admin->id]);
        $this->actingAs($operator)->get(route('mpfm_tests.index'))->assertOk();
        $this->get(route('mpfm_tests.show', $own))->assertOk();
        $this->get(route('mpfm_tests.show', $other))->assertForbidden();
        $this->get(route('oil_strings.show', $well))->assertOk()->assertSee('Stored source units')->assertSee('123.45')->assertDontSee('href="'.route('mpfm_tests.show', $other).'"', false);
        $this->get(route('oil_strings.show', ['oil_string' => $well->id, 'source_units' => 'metric']))->assertOk()->assertSee('m³/d');
    }

    public function test_imported_task_report_is_linked_without_faking_department_review(): void
    {
        $owner = $this->user('mpfm_operator');
        $import = $this->queuedImport($owner);
        $well = OilString::where('name', $import->metadata['wellhead_string'])->firstOrFail();
        $task = Task::create(['title' => 'Assigned import', 'monthly_plan_id' => null, 'department_id' => Department::where('code', 'MPFM')->firstOrFail()->id, 'task_type' => 'mpfm', 'state' => TaskState::IN_PROGRESS, 'oil_string_id' => $well->id, 'tower_id' => $well->tower_id, 'assigned_to_user_id' => $owner->id, 'created_by_user_id' => $owner->id]);
        $import->update(['metadata' => $import->metadata + ['new_task_id' => $task->id]]);
        app()->call([new ProcessLogImport($import->id), 'handle']);
        $this->get(route('imports.preview', $import))->assertOk();
        $this->post(route('tests.store'), ['summary' => '{}', 'averages' => '{}', 'parsed_data' => '{}', 'filename' => 'sample.vxlog', 'temp_file_path' => $import->path])->assertRedirect();
        $report = MPFMTest::firstOrFail();
        $this->assertSame('submitted', $report->status);
        $this->assertSame($report->id, $task->fresh()->mpfm_test_id);
        $this->assertSame(TaskState::IN_PROGRESS, $task->fresh()->state);
        $this->assertDatabaseHas('report_revisions', ['report_type' => 'mpfm', 'report_id' => $report->id, 'decision' => 'log.imported']);
    }

    public function test_maintenance_slot_does_not_require_calibration_but_blocks_work_overlap(): void
    {
        $admin = $this->user('admin');
        [,,$well,$equipment] = $this->assets($admin);
        $dept = Department::where('code', 'MPFM')->firstOrFail();
        $data = ['title' => 'Equipment service', 'kind' => 'maintenance', 'department_id' => $dept->id, 'test_vessel_id' => $equipment->id, 'starts_at' => now()->addDay()->format('Y-m-d H:i:s'), 'ends_at' => now()->addDays(2)->format('Y-m-d H:i:s')];
        $slot = app(OperationsBooking::class)->reserve($admin, $data);
        $this->assertSame('maintenance', $slot->kind);
        EquipmentCertificate::create(['test_vessel_id' => $equipment->id, 'user_id' => $admin->id, 'reference' => 'After inspection', 'issued_on' => today(), 'expires_on' => today()->addYear()]);
        $data['kind'] = 'work';
        $this->expectException(ValidationException::class);
        app(OperationsBooking::class)->reserve($admin, $data);
    }
}
