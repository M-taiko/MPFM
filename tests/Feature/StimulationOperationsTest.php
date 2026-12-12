<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\StimulationOperation as Op;
use App\Domains\Stimulation\Models\StimulationReading;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Domains\Stimulation\Services\OperationAnalysis;
use App\Domains\Stimulation\Services\OperationWorkflow;
use App\Domains\Stimulation\Services\PumpingData;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilField;
use App\Models\OilString;
use App\Models\TestVesselTest;
use App\Models\Tower;
use App\Models\User;
use Database\Seeders\StimulationDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StimulationOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Tower $site;
    private OilString $well;
    private EquipmentPackage $package;
    private OperationWorkflow $wf;
    private PumpingData $pd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::where('code', 'STIMULATION')->firstOrFail();
        $field = OilField::create(['name' => 'Field', 'code' => 'F1']);
        $this->site = Tower::create(['name' => 'Site A', 'code' => 'SA', 'oil_field_id' => $field->id]);
        $this->well = OilString::create(['tower_id' => $this->site->id, 'name' => 'SA-1/1', 'code' => 'SA11', 'string_number' => 1]);
        $this->package = EquipmentPackage::create(['department_id' => $this->dept->id, 'code' => 'P1', 'name' => 'Spread 1'])->fresh();
        $this->wf = app(OperationWorkflow::class);
        $this->pd = app(PumpingData::class);
    }

    private function person(string $job): User
    {
        $u = User::factory()->create(['department_id' => $this->dept->id]);
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $this->dept->id, 'job' => $job]);

        return $u;
    }

    private function data(array $over = []): array
    {
        return $over + ['operation_type' => 'matrix_acidizing', 'oil_string_id' => $this->well->id, 'equipment_package_id' => $this->package->id, 'max_treating_pressure_psi' => 3000, 'displacement_volume_bbl' => 30];
    }

    private function stages(): array
    {
        return [['name' => 'Pre-flush', 'stage_type' => 'preflush', 'planned_volume_bbl' => 40], ['name' => 'Acid', 'stage_type' => 'acid', 'planned_volume_bbl' => 100]];
    }

    private function running(User $op, ?\Illuminate\Support\Carbon $start = null): Op
    {
        $o = $this->wf->create($op, $this->data(), $this->stages());

        return $this->wf->start($op, $o, $start ?? now()->subHours(3));
    }

    public function test_every_type_has_stages_and_a_group(): void
    {
        $this->assertGreaterThanOrEqual(12, count(Op::TYPES));
        foreach (Op::TYPES as $key => $t) {
            $this->assertNotEmpty($t[4], "$key has default stages");
            foreach ($t[4] as [$name, $type]) {
                $this->assertArrayHasKey($type, Op::STAGE_TYPES, "$key stage type $type");
            }
        }
    }

    public function test_operator_plans_and_starts_without_approval_and_numbers_are_sequential(): void
    {
        $op = $this->person('operator');
        $a = $this->wf->create($op, $this->data(), $this->stages(), true);
        $this->assertSame('in_progress', $a->status);
        $this->assertMatchesRegularExpression('/^STO-\d{4}-0001$/', $a->operation_no);
        $this->assertSame([1, 2], $a->stages()->pluck('seq')->all());
        $this->expectException(ValidationException::class);   // the package is busy with the first job
        $this->wf->create($op, $this->data(), $this->stages(), true);
    }

    public function test_roles_for_each_step(): void
    {
        $operator = $this->person('operator');
        $assistant = $this->person('assistant_operator');
        $helper = $this->person('helper');
        $sup = $this->person('supervisor');
        foreach ([$assistant, $helper] as $u) {
            try {
                $this->wf->create($u, $this->data(), $this->stages());
                $this->fail('only operators and above plan jobs');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $o = $this->running($operator);
        $this->pd->add($assistant, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1500, 'rate_bpm' => 2]);   // assistants record
        try {
            $this->pd->add($helper, $o, ['recorded_at' => now()->subMinutes(30), 'treating_pressure_psi' => 1500, 'rate_bpm' => 2]);
            $this->fail('helpers only look');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $this->wf->complete($assistant, $o, null);
            $this->fail('assistants cannot complete');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->wf->complete($operator, $o, 'done');
        foreach ([$operator, $assistant] as $u) {
            try {
                $this->wf->approve($u, $o->fresh(), null);
                $this->fail('only the supervisor approves');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->wf->approve($sup, $o->fresh(), 'ok');
        $this->assertSame('approved', $o->fresh()->status);
    }

    public function test_cumulative_volume_follows_the_newest_reading_not_the_oldest(): void
    {
        $op = $this->person('operator');
        $o = $this->running($op, now()->subHours(2));
        $t = now()->subHours(2);
        // 10 min at 2 bpm, 10 min at 4 bpm, 10 min at 0 bpm → 20 + 40 + 0
        foreach ([[0, 1000, 2], [10, 1200, 2], [20, 1500, 4], [30, 1100, 0]] as [$min, $p, $r]) {
            $this->pd->add($op, $o, ['recorded_at' => $t->copy()->addMinutes($min), 'treating_pressure_psi' => $p, 'rate_bpm' => $r]);
        }
        $this->assertSame([0.0, 20.0, 60.0, 60.0], $o->readings()->pluck('cumulative_volume_bbl')->map(fn ($v) => (float) $v)->all(), 'monotonic: rate × minutes since the previous reading');
        $this->assertEquals(60, $o->lastReading()->cumulative_volume_bbl);
        $this->assertEquals(30, $o->readings()->first()->recorded_at->diffInMinutes($o->lastReading()->recorded_at));
    }

    public function test_reading_rules(): void
    {
        $op = $this->person('operator');
        $o = $this->running($op, now()->subHours(2));
        $base = now()->subHour();
        $this->pd->add($op, $o, ['recorded_at' => $base, 'treating_pressure_psi' => 1000, 'rate_bpm' => 2, 'cumulative_volume_bbl' => 10]);
        $bad = [
            ['recorded_at' => $base->copy()->subMinutes(5), 'treating_pressure_psi' => 1000, 'rate_bpm' => 2],                       // older than the last reading
            ['recorded_at' => now()->subHours(3), 'treating_pressure_psi' => 1000, 'rate_bpm' => 2],                                  // before the job started
            ['recorded_at' => now()->addHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 2],                                    // future
            ['recorded_at' => $base->copy()->addMinute(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 2, 'cumulative_volume_bbl' => 5], // volume going down
            ['recorded_at' => $base->copy()->addMinute(), 'treating_pressure_psi' => 99999, 'rate_bpm' => 2],                        // absurd pressure
            ['recorded_at' => $base->copy()->addMinute(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 2, 'stimulation_stage_id' => 9999],
        ];
        foreach ($bad as $i => $row) {
            try {
                $this->pd->add($op, $o, $row);
                $this->fail("row $i must be refused");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame(1, $o->readings()->count());
    }

    public function test_bulk_paste_is_all_or_nothing_and_rolls_past_midnight(): void
    {
        $op = $this->person('operator');
        $start = now('Asia/Dubai')->subHours(2)->utc();
        $o = $this->running($op, $start);
        $first = now('Asia/Dubai')->subMinutes(100);
        $text = "time,pressure,rate\n".$first->format('H:i').", 1500, 2\n".$first->copy()->addMinutes(3)->format('H:i').", 1550, 2.5\n".$first->copy()->addMinutes(6)->format('H:i').", 1600, 3, 25";
        $this->assertSame(3, $this->pd->import($op, $o, $text, $o->stages()->first()->id));
        $this->assertSame(3, $o->readings()->count());
        $this->assertEquals(25, $o->lastReading()->cumulative_volume_bbl);
        try {
            $this->pd->import($op, $o, $first->copy()->addMinutes(9)->format('H:i').", 1700, 3\nnot a reading", null);
            $this->fail('a bad line rejects the whole paste');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Line 2', $e->errors()['paste'][0]);
        }
        $this->assertSame(3, $o->readings()->count());
        $this->expectException(ValidationException::class);
        $this->pd->import($op, $o, "# nothing here\n", null);
    }

    public function test_complete_needs_data_and_sets_end_to_the_last_reading(): void
    {
        $op = $this->person('operator');
        $o = $this->running($op, now()->subHours(2));
        try {
            $this->wf->complete($op, $o, null);
            $this->fail('no data, no completion');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->pd->add($op, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1]);
        $this->pd->add($op, $o, ['recorded_at' => now()->subMinutes(20), 'treating_pressure_psi' => 1100, 'rate_bpm' => 1]);
        $done = $this->wf->complete($op, $o, 'summary');
        $this->assertTrue($done->ended_at->equalTo($o->lastReading()->recorded_at), 'ended_at is the NEWEST reading');
        $this->expectException(ValidationException::class);   // pumping data is closed once completed
        $this->pd->add($op, $o->fresh(), ['recorded_at' => now()->subMinutes(5), 'treating_pressure_psi' => 1, 'rate_bpm' => 1]);
    }

    public function test_send_back_reopens_the_job_and_needs_a_reason(): void
    {
        $op = $this->person('operator');
        $sup = $this->person('supervisor');
        $o = $this->running($op, now()->subHours(2));
        $this->pd->add($op, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1]);
        $this->wf->complete($op, $o, 'x');
        try {
            $this->wf->sendBack($sup, $o->fresh(), ' ');
            $this->fail('reason required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('return_note', $e->errors());
        }
        $back = $this->wf->sendBack($sup, $o->fresh(), 'Missing the diverter stage');
        $this->assertSame('in_progress', $back->status);
        $this->assertNull($back->ended_at);
        $this->pd->add($op, $back, ['recorded_at' => now()->subMinutes(10), 'treating_pressure_psi' => 1200, 'rate_bpm' => 1]);   // can record again
        $this->assertSame(2, $back->readings()->count());
    }

    public function test_cancel_and_edit_rules(): void
    {
        $op = $this->person('operator');
        $planned = $this->wf->create($op, $this->data(), $this->stages());
        $edited = $this->wf->update($op, $planned, $this->data(['objective' => 'New aim']), [['id' => $planned->stages->first()->id, 'name' => 'Renamed', 'stage_type' => 'preflush']]);
        $this->assertSame(['Renamed'], $edited->stages()->pluck('name')->all(), 'a stage left out of the form is removed while it has no data');
        $this->wf->cancel($op, $planned, 'Wrong well');
        $this->assertSame('cancelled', $planned->fresh()->status);
        try {
            $this->wf->update($op, $planned->fresh(), $this->data(), $this->stages());
            $this->fail('cancelled jobs are closed');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $o = $this->running($op, now()->subHours(2));
        $this->pd->add($op, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1, 'stimulation_stage_id' => $o->stages()->first()->id]);
        try {
            $this->wf->update($op, $o, $this->data(), [['name' => 'Only new', 'stage_type' => 'acid']]);
            $this->fail('a stage with pumping data cannot be dropped');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stages', $e->errors());
        }
        $this->assertSame(2, $o->stages()->count());
    }

    public function test_chemical_use_comes_off_the_package_on_board_stock(): void
    {
        $admin = $this->person('department_admin');
        $op = $this->person('operator');
        $stock = app(ChemicalStockService::class);
        $c = Chemical::create(['code' => 'HCL', 'name' => 'HCl 15%', 'category' => 'acid', 'unit' => 'bbl', 'is_active' => true]);
        $stock->receive($admin, $c, $this->site, 50, 'OLD', now()->addDays(20), now()->subDay());
        $stock->receive($admin, $c, $this->site, 100, 'NEW', now()->addDays(200), now()->subDay());
        $o = $this->running($op, now()->subHours(2));
        try {
            $stock->consume($op, $o, $c, 5, now());
            $this->fail('nothing on board yet');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }
        $stock->load($op, $c, $this->site, $this->package, 80, now()->subHour());   // 50 OLD + 30 NEW
        $moves = $stock->consume($op, $o, $c, 60, now());
        $this->assertSame(['OLD' => 50.0, 'NEW' => 10.0], $moves->mapWithKeys(fn ($m) => [$m->lot->batch_no => $m->quantity])->all());
        $this->assertEquals(20, $stock->onBoard($this->package, $c)->sum('onboard'));
        $this->assertEquals(70, $stock->lotBalances($c, $this->site)->sum('remaining'), 'site stock is untouched by consumption');
        $this->assertSame(2, $o->consumptions()->count());
        $this->assertEquals(0, $stock->onBoard($this->package, $c)->sum('onboard') - 20);
        $this->pd->add($op, $o, ['recorded_at' => now()->subMinutes(5), 'treating_pressure_psi' => 1, 'rate_bpm' => 1]);
        $this->wf->complete($op, $o->fresh(), null);
        $this->expectException(ValidationException::class);   // not once the job has finished
        $stock->consume($op, $o->fresh(), $c, 1, now());
    }

    public function test_analysis_reports_stage_actuals_and_limit_exceedances(): void
    {
        $op = $this->person('operator');
        $o = $this->running($op, now()->subHours(2));
        [$s1, $s2] = $o->stages()->get();
        $t = now()->subHours(2);
        foreach ([[0, 1500, 2, $s1], [10, 1600, 2, $s1], [20, 2900, 4, $s2], [30, 3200, 4, $s2], [40, 2000, 0, $s2]] as [$m, $p, $r, $s]) {
            $this->pd->add($op, $o, ['recorded_at' => $t->copy()->addMinutes($m), 'treating_pressure_psi' => $p, 'rate_bpm' => $r, 'stimulation_stage_id' => $s->id]);
        }
        $stats = app(OperationAnalysis::class)->stats($o->fresh());
        $this->assertSame(5, $stats['count']);
        $this->assertEquals(100, $stats['volume']);                 // 0 + 20 + 40 + 40 + 0
        $this->assertSame(3200.0, $stats['max_pressure']);
        $this->assertSame(1, $stats['over_limit']);
        $this->assertEquals(20, $stats['stages'][0]['actual']);     // stage 1 pumped its own 20 bbl
        $this->assertEquals(80, $stats['stages'][1]['actual']);
        $this->assertEquals(50, $stats['stages'][0]['pct']);
        $chart = app(OperationAnalysis::class)->chart($o->fresh());
        $this->assertSame([0.0, 10.0, 20.0, 30.0, 40.0], array_map('floatval', array_column($chart['readings']->all(), 't')));
    }

    public function test_evaluation_from_tests_or_typed_values(): void
    {
        $op = $this->person('operator');
        $sup = $this->person('supervisor');
        $o = $this->running($op, now()->subHours(2));
        $this->pd->add($op, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1]);
        try {
            $this->wf->evaluate($sup, $o, ['pre_oil_rate' => 100]);
            $this->fail('evaluate only finished jobs');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $this->wf->complete($op, $o, null);
        $vessel = \App\Models\TestVessel::create(['name' => 'Unit', 'code' => 'TU1', 'status' => 'active']);
        $mk = fn (int $well, string $date, float $oil, float $gas = 1, float $wc = 10) => TestVesselTest::forceCreate([
            'test_vessel_id' => $vessel->id, 'oil_field_id' => $this->site->oil_field_id, 'tower_id' => $this->site->id, 'oil_string_id' => $well, 'test_date' => $date,
            'oil_rate' => $oil, 'gas_rate' => $gas, 'water_cut' => $wc, 'pressure' => 200, 'temperature' => 80, 'status' => 'approved', 'shift' => 'morning', 'user_id' => $sup->id]);
        $pre = $mk($this->well->id, now()->subDays(3)->toDateString(), 100, 1, 10);
        $post = $mk($this->well->id, now()->addDay()->toDateString(), 180, 2, 12);
        $other = $mk(OilString::create(['tower_id' => $this->site->id, 'name' => 'SA-2/1', 'code' => 'SA21', 'string_number' => 1])->id, now()->toDateString(), 999);

        try {
            $this->wf->evaluate($op, $o->fresh(), ['pre_ref' => "tv:{$pre->id}"]);
            $this->fail('operators do not evaluate');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $this->wf->evaluate($sup, $o->fresh(), ['post_ref' => "tv:{$other->id}"]);
            $this->fail('a test of another well is refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('post_ref', $e->errors());
        }
        $e = $this->wf->evaluate($sup, $o->fresh(), ['pre_ref' => "tv:{$pre->id}", 'post_ref' => "tv:{$post->id}", 'skin_before' => 6, 'skin_after' => 0]);
        $this->assertEquals(80.0, $e->oilGainPct());
        $this->assertSame('successful', $e->outcome, 'defaults to the suggestion');
        $e = $this->wf->evaluate($sup, $o->fresh(), ['pre_ref' => null, 'post_ref' => null, 'pre_oil_rate' => 100, 'post_oil_rate' => 103, 'outcome' => null]);
        $this->assertSame('unsuccessful', $e->outcome, 'a blank outcome follows the new numbers (+3% oil)');
        $e = $this->wf->evaluate($sup, $o->fresh(), ['pre_oil_rate' => 100, 'post_oil_rate' => 112, 'outcome' => 'partial']);
        $this->assertSame('partial', $e->outcome);
        $this->assertSame('unsuccessful', (new Op(['pre_oil_rate' => 100, 'post_oil_rate' => 101]))->suggestedOutcome());
    }

    public function test_pages_and_posts_over_http(): void
    {
        $opr = $this->person('operator');
        $sup = $this->person('supervisor');
        $c = Chemical::create(['code' => 'X', 'name' => 'Acid X', 'category' => 'acid', 'unit' => 'bbl', 'is_active' => true]);
        $this->actingAs($opr);
        $this->get('/stimulation/operations')->assertOk();
        $this->get('/stimulation/operations/create')->assertOk()->assertSee('Matrix acidizing')->assertSee('Hydraulic fracturing');
        $this->actingAs($this->person('helper'))->get('/stimulation/operations/create')->assertForbidden();
        $this->actingAs($this->person('helper'))->get('/stimulation/operations')->assertOk();

        $payload = $this->data(['stages' => [['name' => 'Acid', 'stage_type' => 'acid', 'chemical_id' => $c->id, 'planned_volume_bbl' => 80], ['name' => '', 'stage_type' => 'other']]]);
        $this->actingAs($opr)->post('/stimulation/operations', ['stages' => []] + $payload)->assertSessionHasErrors('stages');
        $this->actingAs($opr)->post('/stimulation/operations', $payload)->assertRedirect();
        $o = Op::firstOrFail();
        $this->assertSame('planned', $o->status);
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/start", ['started_at' => now('Asia/Dubai')->subHours(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $o->fresh()->status);
        $this->assertSame(1, $o->stages()->count(), 'blank rows are dropped');

        $when = now('Asia/Dubai')->subMinutes(20)->format('Y-m-d\TH:i');
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/readings", ['recorded_at' => $when, 'treating_pressure_psi' => 1800, 'rate_bpm' => 3])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/readings", ['recorded_at' => $when, 'treating_pressure_psi' => 'abc', 'rate_bpm' => 3])->assertSessionHasErrors('treating_pressure_psi');
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/readings/import", ['paste' => now('Asia/Dubai')->subMinutes(10)->format('H:i').', 1900, 3.2'])->assertSessionHasNoErrors();
        $this->assertSame(2, $o->readings()->count());
        $this->actingAs($this->person('helper'))->post("/stimulation/operations/{$o->id}/readings", ['recorded_at' => $when, 'treating_pressure_psi' => 1, 'rate_bpm' => 1])->assertForbidden();

        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Treatment replay')->assertSee('Finish the job')->assertDontSee('Supervisor approval');
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/complete", ['summary' => 'All good'])->assertRedirect();
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/approval", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($sup)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Supervisor approval')->assertSee('All good');
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/approval", ['decision' => 'return'])->assertSessionHasErrors('return_note');
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/approval", ['decision' => 'approve', 'note' => 'ok'])->assertRedirect();
        $this->assertSame('approved', $o->fresh()->status);
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/evaluation", ['pre_oil_rate' => 100, 'post_oil_rate' => 150, 'skin_before' => 5, 'skin_after' => 1])->assertSessionHasNoErrors();
        $this->actingAs($sup)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('+50%')->assertSee('Successful');
        $this->actingAs($sup)->get('/stimulation/operations?status=approved')->assertOk()->assertSee($o->operation_no);
        $this->actingAs($sup)->get('/stimulation')->assertOk()->assertSee('Jobs in the field');
        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}/edit")->assertNotFound();
    }

    public function test_stages_can_be_added_and_removed_from_the_job_page_by_authorised_people(): void
    {
        $opr = $this->person('operator');
        $assistant = $this->person('assistant_operator');
        $helper = $this->person('helper');
        $o = $this->wf->create($opr, $this->data(), $this->stages());
        $payload = ['name' => 'Extra diverter', 'stage_type' => 'diverter', 'planned_volume_bbl' => 15];

        // the page offers the buttons only to people who may use them
        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Add stage')->assertSee('Start the job first');
        $this->actingAs($assistant)->get("/stimulation/operations/{$o->id}")->assertOk()->assertDontSee('Add a stage to this job');
        $this->actingAs($helper)->get("/stimulation/operations/{$o->id}")->assertOk()->assertDontSee('Add a stage to this job')->assertDontSee('id="actions"', false);
        $this->actingAs($assistant)->post("/stimulation/operations/{$o->id}/stages", $payload)->assertForbidden();
        $this->actingAs($helper)->post("/stimulation/operations/{$o->id}/stages", $payload)->assertForbidden();

        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/stages", $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/stages", ['name' => '', 'stage_type' => 'bogus'])->assertSessionHasErrors(['name', 'stage_type']);
        $this->assertSame([1, 2, 3], $o->stages()->pluck('seq')->all());
        $this->assertSame('Extra diverter', $o->stages()->get()->last()->name);

        // once running, the entry buttons appear for those who may record
        $this->wf->start($opr, $o, now()->subHours(2));
        $this->actingAs($assistant)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Record a reading')->assertSee('data-goto="#entry-reading"', false)->assertDontSee('Add a stage to this job');
        $first = $o->stages()->first();
        $this->pd->add($opr, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1, 'stimulation_stage_id' => $first->id]);
        $extra = $o->stages()->where('name', 'Extra diverter')->first();
        $this->actingAs($opr)->delete("/stimulation/operations/{$o->id}/stages/{$first->id}")->assertSessionHasErrors('stages');   // has pumping data
        $this->actingAs($assistant)->delete("/stimulation/operations/{$o->id}/stages/{$extra->id}")->assertForbidden();
        $this->actingAs($opr)->delete("/stimulation/operations/{$o->id}/stages/{$extra->id}")->assertSessionHasNoErrors();
        $this->assertSame([1, 2], $o->stages()->pluck('seq')->all(), 'order closes up after a removal');

        $this->pd->add($opr, $o, ['recorded_at' => now()->subMinutes(30), 'treating_pressure_psi' => 1100, 'rate_bpm' => 1]);
        $this->wf->complete($opr, $o->fresh(), null);
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/stages", $payload)->assertSessionHasErrors('stages');   // finished jobs are closed
    }

    public function test_stage_and_reading_edit_buttons_and_rules(): void
    {
        $opr = $this->person('operator');
        $assistant = $this->person('assistant_operator');
        $other = $this->person('assistant_operator');
        $o = $this->running($opr, now()->subHours(3));
        $stage = $o->stages()->first();
        $t = now()->subHours(2);
        $r1 = $this->pd->add($opr, $o, ['recorded_at' => $t, 'treating_pressure_psi' => 1000, 'rate_bpm' => 2, 'stimulation_stage_id' => $stage->id]);
        $r2 = $this->pd->add($assistant, $o, ['recorded_at' => $t->copy()->addMinutes(10), 'treating_pressure_psi' => 1200, 'rate_bpm' => 2]);          // cum 20
        $r3 = $this->pd->add($opr, $o, ['recorded_at' => $t->copy()->addMinutes(20), 'treating_pressure_psi' => 1300, 'rate_bpm' => 2]);                // cum 40

        // the edit buttons are on the page for the right people
        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee("stage-edit-{$stage->id}", false)->assertSee("rd-edit-{$r2->id}", false);
        $this->actingAs($assistant)->get("/stimulation/operations/{$o->id}")->assertOk()->assertDontSee("stage-edit-{$stage->id}", false)->assertSee("rd-edit-{$r2->id}", false)->assertDontSee("rd-edit-{$r1->id}", false);
        $this->actingAs($this->person('helper'))->get("/stimulation/operations/{$o->id}")->assertOk()->assertDontSee('rd-edit-', false);

        // stages: operators edit (even with data on them), assistants do not
        $up = ['name' => 'Pre-flush (revised)', 'stage_type' => 'preflush', 'fluid' => '2% KCl', 'planned_volume_bbl' => 55];
        $this->actingAs($assistant)->put("/stimulation/operations/{$o->id}/stages/{$stage->id}", $up)->assertForbidden();
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/stages/{$stage->id}", ['name' => ''] + $up)->assertSessionHasErrors('name');
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/stages/{$stage->id}", $up)->assertSessionHasNoErrors();
        $this->assertSame('Pre-flush (revised)', $stage->fresh()->name);
        $this->assertSame($stage->id, $r1->fresh()->stimulation_stage_id, 'recorded data stays on the stage');

        // readings: only the recorder or an operator; must stay between the neighbours
        $row = fn ($r, array $over = []) => $over + ['recorded_at' => $r->recorded_at->copy()->setTimezone('Asia/Dubai')->format('Y-m-d\TH:i'), 'treating_pressure_psi' => $r->treating_pressure_psi, 'rate_bpm' => $r->rate_bpm, 'cumulative_volume_bbl' => $r->cumulative_volume_bbl];
        $this->actingAs($other)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2))->assertForbidden();
        $this->actingAs($assistant)->put("/stimulation/operations/{$o->id}/readings/{$r1->id}", $row($r1))->assertForbidden();
        $this->actingAs($assistant)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2, ['treating_pressure_psi' => 1250]))->assertSessionHasNoErrors();
        $this->assertSame(1250.0, (float) $r2->fresh()->treating_pressure_psi);
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2, ['cumulative_volume_bbl' => 45]))->assertSessionHasErrors('cumulative_volume_bbl');   // above the next reading (40)
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2, ['cumulative_volume_bbl' => -1]))->assertSessionHasErrors('cumulative_volume_bbl');
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2, ['recorded_at' => $t->copy()->addMinutes(30)->setTimezone('Asia/Dubai')->format('Y-m-d\TH:i')]))->assertSessionHasErrors('recorded_at');   // after the next reading
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2, ['cumulative_volume_bbl' => 25]))->assertSessionHasNoErrors();
        $this->assertEquals(25, $r2->fresh()->cumulative_volume_bbl);

        $this->wf->complete($opr, $o->fresh(), null);
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/readings/{$r2->id}", $row($r2))->assertSessionHasErrors('status');   // closed once completed
        $this->actingAs($opr)->put("/stimulation/operations/{$o->id}/stages/{$stage->id}", $up)->assertSessionHasErrors('stages');
    }

    public function test_approved_jobs_are_locked_with_a_notice_and_supervisors_can_reopen(): void
    {
        $opr = $this->person('operator');
        $sup = $this->person('supervisor');
        $o = $this->running($opr, now()->subHours(2));
        $this->pd->add($opr, $o, ['recorded_at' => now()->subHour(), 'treating_pressure_psi' => 1000, 'rate_bpm' => 1]);
        $this->wf->complete($opr, $o, 'done');
        $this->wf->approve($sup, $o->fresh(), 'ok');

        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('approved and locked')->assertDontSee('Add a stage to this job')->assertDontSee('Reopen for correction');
        $this->actingAs($sup)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Reopen for correction');
        $this->actingAs($opr)->post("/stimulation/operations/{$o->id}/reopen", ['return_note' => 'x'])->assertForbidden();
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/reopen", ['return_note' => ''])->assertSessionHasErrors('return_note');
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/reopen", ['return_note' => 'Wrong volume in stage 2'])->assertSessionHasNoErrors();
        $o = $o->fresh();
        $this->assertSame('in_progress', $o->status);
        $this->assertNull($o->approved_by);
        $this->assertSame('Wrong volume in stage 2', $o->return_note);
        $this->actingAs($opr)->get("/stimulation/operations/{$o->id}")->assertOk()->assertSee('Add a stage to this job')->assertSee('Sent back by the supervisor');
        $this->actingAs($sup)->post("/stimulation/operations/{$o->id}/reopen", ['return_note' => 'again'])->assertSessionHasErrors('status');   // only approved jobs
    }

    public function test_new_job_button_only_for_people_who_can_create(): void
    {
        $this->actingAs($this->person('operator'))->get('/stimulation/operations')->assertOk()->assertSee(route('stimulation.operations.create'), false)->assertSee('New job');
        $this->actingAs($this->person('supervisor'))->get('/stimulation/operations')->assertOk()->assertSee(route('stimulation.operations.create'), false);
        foreach (['assistant_operator', 'helper'] as $job) {
            $this->actingAs($this->person($job))->get('/stimulation/operations')->assertOk()->assertDontSee(route('stimulation.operations.create'), false);
        }
    }

    public function test_demo_seeder_walks_a_job_through_the_whole_life_cycle(): void
    {
        $this->seed(StimulationDemoSeeder::class);
        $by = Op::pluck('status', 'operation_no')->all();
        $this->assertSame(['approved', 'completed', 'in_progress', 'planned'], array_values($by));
        $waiting = Op::where('status', 'completed')->firstOrFail();
        $this->assertGreaterThan(30, $waiting->readings()->count());
        $this->assertGreaterThan(300, (float) $waiting->lastReading()->cumulative_volume_bbl);
        $this->assertSame(5, $waiting->consumptions()->count());
        $this->assertSame('successful', Op::where('status', 'approved')->firstOrFail()->outcome);
        $this->assertSame(1, app(OperationAnalysis::class)->stats($waiting)['over_limit'], 'the demo shows the pressure alert');
        $counts = [Op::count(), StimulationReading::count()];
        $this->seed(StimulationDemoSeeder::class);
        $this->assertSame($counts, [Op::count(), StimulationReading::count()]);
    }
}
