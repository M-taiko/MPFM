<?php

namespace Tests\Feature;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalMovement;
use App\Domains\Stimulation\Models\ChemicalRequest;
use App\Domains\Stimulation\Services\ChemicalRequestService;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilField;
use App\Models\Tower;
use App\Models\User;
use Database\Seeders\StimulationDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StimulationChemicalsTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Tower $site;
    private EquipmentPackage $package;
    private ChemicalStockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::where('code', 'STIMULATION')->firstOrFail();
        $field = OilField::create(['name' => 'Field', 'code' => 'F1']);
        $this->site = Tower::create(['name' => 'Site A', 'code' => 'SA', 'oil_field_id' => $field->id]);
        $this->package = EquipmentPackage::create(['department_id' => $this->dept->id, 'code' => 'P1', 'name' => 'Spread 1'])->fresh();
        $this->stock = app(ChemicalStockService::class);
    }

    private function person(string $job): User
    {
        $u = User::factory()->create(['department_id' => $this->dept->id]);
        DepartmentAppointment::create(['user_id' => $u->id, 'department_id' => $this->dept->id, 'job' => $job]);

        return $u;
    }

    private function chemical(array $over = []): Chemical
    {
        static $n = 0;
        $n++;

        return Chemical::create($over + ['code' => "CH-$n", 'name' => "Chem $n", 'category' => 'acid', 'unit' => 'bbl', 'is_active' => true]);
    }

    private function receive(User $by, Chemical $c, float $qty, string $batch, int $expiresInDays, ?Tower $site = null)
    {
        return $this->stock->receive($by, $c, $site ?? $this->site, $qty, $batch, now()->addDays($expiresInDays), now()->subHour());
    }

    private function site(): float
    {
        return (float) ChemicalMovement::sum('site_delta');
    }

    public function test_receipt_creates_a_lot_and_rejects_bad_input(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $this->receive($admin, $c, 100, 'B1', 90);
        $this->assertEquals(100, $this->stock->lotBalances($c, $this->site)->sum('remaining'));
        $this->receive($admin, $c, 40, 'B1', 90);
        $this->assertCount(1, $this->stock->lotBalances($c, $this->site), 'same batch tops up the same lot');
        $this->assertEquals(140, $this->stock->lotBalances($c, $this->site)->sum('remaining'));

        foreach ([
            fn () => $this->stock->receive($admin, $c, $this->site, 10, 'OLD', now()->subDay(), now()),     // already expired
            fn () => $this->stock->receive($admin, $c, $this->site, 10, 'B1', now()->addDays(10), now()),   // batch exists with another expiry
            fn () => $this->stock->receive($admin, $c, $this->site, 0, 'Z', now()->addDays(10), now()),     // zero
        ] as $bad) {
            try {
                $bad();
                $this->fail('should be refused');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertEquals(140, $this->site(), 'refused entries leave no trace');
    }

    public function test_load_uses_oldest_expiry_first_and_balances_follow_the_ledger(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $op = $this->person('operator');
        $this->receive($admin, $c, 50, 'SOON', 10);
        $this->receive($admin, $c, 100, 'LATER', 100);

        $moves = $this->stock->load($op, $c, $this->site, $this->package, 70, now());
        $this->assertCount(2, $moves);
        $this->assertSame(['SOON' => 50.0, 'LATER' => 20.0], $moves->mapWithKeys(fn ($m) => [$m->lot->batch_no => $m->quantity])->all());
        $this->assertEquals(80, $this->stock->lotBalances($c, $this->site)->sum('remaining'));
        $this->assertEquals(70, $this->stock->onBoard($this->package, $c)->sum('onboard'));
        $this->assertEquals(150, $this->site() + 70, 'site + on board = everything received');
    }

    public function test_load_refuses_more_than_usable_and_skips_expired_lots(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $this->receive($admin, $c, 30, 'GOOD', 60);
        // an expired lot with stock (it expired after being received)
        $lot = \App\Domains\Stimulation\Models\ChemicalLot::create(['chemical_id' => $c->id, 'tower_id' => $this->site->id, 'batch_no' => 'STALE', 'expires_on' => now()->subDays(3)]);
        ChemicalMovement::create(['chemical_id' => $c->id, 'chemical_lot_id' => $lot->id, 'tower_id' => $this->site->id, 'type' => 'receipt', 'quantity' => 500, 'site_delta' => 500, 'occurred_at' => now()->subMonth(), 'recorded_by' => $admin->id]);

        try {
            $this->stock->load($admin, $c, $this->site, $this->package, 31, now());
            $this->fail('only 30 usable');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }
        $this->stock->load($admin, $c, $this->site, $this->package, 30, now());
        $this->assertSame('GOOD', $this->stock->onBoard($this->package, $c)->first()->batch_no);
        $totals = $this->stock->totals($this->site)[$c->id];
        $this->assertEquals(['total' => 500.0, 'expired' => 500.0, 'usable' => 0.0], $totals);
    }

    public function test_return_goes_back_to_the_lots_it_came_from_and_cannot_exceed_on_board(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $this->receive($admin, $c, 40, 'A', 20);
        $this->receive($admin, $c, 40, 'B', 80);
        $this->stock->load($admin, $c, $this->site, $this->package, 60, now()->subMinutes(30));
        $this->stock->returnToSite($admin, $c, $this->package, 25, now());
        $this->assertEquals(35, $this->stock->onBoard($this->package, $c)->sum('onboard'));
        $this->assertEquals(45, $this->stock->lotBalances($c, $this->site)->sum('remaining'));
        $this->assertEquals(25, $this->stock->lotBalances($c, $this->site)->firstWhere('batch_no', 'A')->remaining, 'returned into the oldest-expiry lot it carried');

        $this->expectException(ValidationException::class);
        $this->stock->returnToSite($admin, $c, $this->package, 36, now());
    }

    public function test_adjustment_rules(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $sup = $this->person('supervisor');
        $op = $this->person('operator');
        $m = $this->receive($admin, $c, 50, 'A', 60);
        $lot = $m->lot;

        $this->stock->adjust($sup, $lot, -5, 'Count found 45', now());
        $this->assertEquals(45, $this->site());
        $this->stock->adjust($sup, $lot, 2.5, 'Found a drum', now());
        $this->assertEquals(47.5, $this->site());

        foreach ([[-100, 'Too much'], [3, '  '], [0, 'Nothing']] as [$delta, $why]) {
            try {
                $this->stock->adjust($sup, $lot, $delta, $why, now());
                $this->fail('refused');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        try {
            $this->stock->adjust($op, $lot, -1, 'Operators do not adjust', now());
            $this->fail('forbidden');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_roles_for_stock_actions(): void
    {
        $c = $this->chemical();
        foreach (['helper' => false, 'assistant_operator' => true, 'operator' => true, 'supervisor' => true] as $job => $allowed) {
            $u = $this->person($job);
            try {
                $this->stock->receive($u, $c, $this->site, 1, "B-$job", now()->addDays(30), now());
                $this->assertTrue($allowed, "$job must not receive stock");
            } catch (HttpException $e) {
                $this->assertFalse($allowed, "$job should be able to receive stock");
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_load_needs_a_stimulation_package(): void
    {
        $c = $this->chemical();
        $admin = $this->person('department_admin');
        $this->receive($admin, $c, 10, 'A', 30);
        $other = EquipmentPackage::create(['department_id' => Department::where('code', '!=', 'STIMULATION')->value('id'), 'code' => 'X', 'name' => 'Other']);
        $this->expectException(ValidationException::class);
        $this->stock->load($admin, $c, $this->site, $other, 5, now());
    }

    public function test_alerts_low_stock_and_expiring(): void
    {
        $admin = $this->person('department_admin');
        $low = $this->chemical(['reorder_level' => 100]);
        $fine = $this->chemical(['reorder_level' => 10]);
        $this->receive($admin, $low, 60, 'L1', 200);
        $this->receive($admin, $fine, 60, 'F1', 20);
        $alerts = $this->stock->lowStock();
        $this->assertSame([$low->id], $alerts->pluck('chemical.id')->all());
        $this->assertEquals(60, $alerts->first()['usable']);
        $this->assertSame(['F1'], $this->stock->expiring(30)->pluck('batch_no')->all());
        $this->assertSame([], $this->stock->expiring(5)->pluck('batch_no')->all());
    }

    public function test_request_workflow_and_receipts_against_it(): void
    {
        $admin = $this->person('department_admin');
        $assistant = $this->person('assistant_operator');
        $op = $this->person('operator');
        $sup = $this->person('supervisor');
        $a = $this->chemical();
        $b = $this->chemical();
        $svc = app(ChemicalRequestService::class);

        $req = $svc->create($assistant, $this->site, $this->package, now()->addWeek(), 'Restock', [['chemical_id' => $a->id, 'quantity' => 100], ['chemical_id' => $a->id, 'quantity' => 20], ['chemical_id' => $b->id, 'quantity' => 50], ['chemical_id' => '', 'quantity' => 5]]);
        $this->assertMatchesRegularExpression('/^CRQ-\d{4}-0001$/', $req->request_no);
        $this->assertSame(2, $req->lines->count(), 'duplicate chemical merged, blank line dropped');
        $this->assertEquals(120, $req->lines->firstWhere('chemical_id', $a->id)->quantity);

        try {
            $svc->decide($op, $req, true, null);
            $this->fail('operators do not approve');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $lineA = $req->lines->firstWhere('chemical_id', $a->id);
        try {
            $this->stock->receive($admin, $a, $this->site, 10, 'EARLY', now()->addDays(30), now(), null, null, $lineA);
            $this->fail('not approved yet');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('chemical_request_line_id', $e->errors());
        }

        $svc->decide($sup, $req, true, null);
        $this->assertSame('approved', $req->fresh()->status);
        $this->stock->receive($admin, $a, $this->site, 120, 'R1', now()->addDays(90), now(), 'DN-1', 'Central', $lineA->fresh());
        $this->assertSame('partially_received', $req->fresh()->status);
        $lineB = $req->lines->firstWhere('chemical_id', $b->id);
        $this->stock->receive($admin, $b, $this->site, 50, 'R2', now()->addDays(90), now(), 'DN-2', 'Central', $lineB->fresh());
        $this->assertSame('received', $req->fresh()->status);
    }

    public function test_request_rejection_cancellation_and_short_close(): void
    {
        $admin = $this->person('department_admin');
        $assistant = $this->person('assistant_operator');
        $other = $this->person('operator');
        $sup = $this->person('supervisor');
        $a = $this->chemical();
        $svc = app(ChemicalRequestService::class);
        $mk = fn (User $u) => $svc->create($u, $this->site, null, null, null, [['chemical_id' => $a->id, 'quantity' => 100]]);

        $r1 = $mk($assistant);
        try {
            $svc->decide($sup, $r1, false, ' ');
            $this->fail('reason required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision_note', $e->errors());
        }
        $svc->decide($sup, $r1, false, 'Budget frozen');
        $this->assertSame('rejected', $r1->fresh()->status);
        try {
            $svc->decide($sup, $r1, true, null);
            $this->fail('already decided');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $r2 = $mk($assistant);
        try {
            $svc->cancel($other, $r2);
            $this->fail('only the requester or an approver may cancel');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $svc->cancel($assistant, $r2);
        $this->assertSame('cancelled', $r2->fresh()->status);

        $r3 = $mk($assistant);
        $svc->decide($sup, $r3, true, null);
        $this->stock->receive($admin, $a, $this->site, 40, 'P', now()->addDays(30), now(), null, null, $r3->lines->first());
        $this->assertSame('partially_received', $r3->fresh()->status);
        $svc->close($sup, $r3);
        $this->assertSame('closed', $r3->fresh()->status);
        try {
            $svc->cancel($sup, $r3->fresh());
            $this->fail('closed requests are final');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_catalogue_rules_over_http(): void
    {
        $sup = $this->person('supervisor');
        $payload = ['code' => 'CHM-1', 'name' => 'HCl 15%', 'category' => 'acid', 'unit' => 'bbl', 'reorder_level' => 50];
        $this->actingAs($this->person('operator'))->post('/stimulation/chemicals', $payload)->assertForbidden();
        $this->actingAs($sup)->post('/stimulation/chemicals', $payload)->assertRedirect();
        $c = Chemical::where('code', 'CHM-1')->firstOrFail();
        $this->actingAs($sup)->post('/stimulation/chemicals', $payload)->assertSessionHasErrors('code');
        $this->actingAs($sup)->post('/stimulation/chemicals', ['code' => 'X', 'unit' => 'barrels'] + $payload)->assertSessionHasErrors('unit');

        $this->receive($this->person('department_admin'), $c, 10, 'A', 40);
        $this->actingAs($sup)->put("/stimulation/chemicals/{$c->id}", ['unit' => 'gal'] + $payload)->assertSessionHasErrors('unit');
        $this->assertSame('bbl', $c->fresh()->unit, 'unit is locked once stock has moved');
        $this->actingAs($this->person('department_admin'))->delete("/stimulation/chemicals/{$c->id}")->assertSessionHasErrors('chemical');
        $this->assertNotSoftDeleted($c);
        $unused = $this->chemical();
        $this->actingAs($this->person('department_admin'))->delete("/stimulation/chemicals/{$unused->id}")->assertRedirect();
        $this->assertSoftDeleted($unused);
    }

    public function test_stock_screens_and_posts_over_http(): void
    {
        $admin = $this->person('department_admin');
        $op = $this->person('operator');
        $c = $this->chemical(['reorder_level' => 500]);
        $when = now('Asia/Dubai')->subMinutes(5)->format('Y-m-d\TH:i');

        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'receipt', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'quantity' => 200, 'batch_no' => 'H1', 'expires_on' => now()->addDays(100)->toDateString(), 'occurred_at' => $when])->assertRedirect(route('stimulation.stock.index'));
        $this->assertEquals(200, $this->site());
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'receipt', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'quantity' => 5, 'expires_on' => now()->subDay()->toDateString(), 'occurred_at' => $when])->assertSessionHasErrors('expires_on');
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'load', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'equipment_package_id' => $this->package->id, 'quantity' => 80, 'occurred_at' => $when])->assertRedirect();
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'load', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'equipment_package_id' => $this->package->id, 'quantity' => 500, 'occurred_at' => $when])->assertSessionHasErrors('quantity');
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'return', 'chemical_id' => $c->id, 'equipment_package_id' => $this->package->id, 'quantity' => 30, 'occurred_at' => $when])->assertRedirect();
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'receipt', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'quantity' => 5, 'occurred_at' => now('Asia/Dubai')->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('occurred_at');
        $lot = $this->stock->lotBalances($c)->first();
        $this->actingAs($op)->post('/stimulation/stock', ['type' => 'adjustment', 'chemical_lot_id' => $lot->id, 'quantity' => -1, 'notes' => 'x', 'occurred_at' => $when])->assertForbidden();
        $this->actingAs($this->person('supervisor'))->post('/stimulation/stock', ['type' => 'adjustment', 'chemical_lot_id' => $lot->id, 'quantity' => -1, 'notes' => 'Count', 'occurred_at' => $when])->assertRedirect();
        $this->assertEquals(200 - 80 + 30 - 1, $this->stock->lotBalances($c, $this->site)->sum('remaining'));
        $this->actingAs($this->person('helper'))->post('/stimulation/stock', ['type' => 'receipt', 'chemical_id' => $c->id, 'tower_id' => $this->site->id, 'quantity' => 1, 'occurred_at' => $when])->assertForbidden();

        $this->actingAs($admin);
        foreach (['receipt', 'load', 'return', 'adjustment'] as $type) {
            $this->get('/stimulation/stock/create?type='.$type)->assertOk();
        }
        $this->get('/stimulation/stock/create?type=bogus')->assertNotFound();
        $this->actingAs($this->person('helper'))->get('/stimulation/stock/create?type=receipt')->assertForbidden();
        $this->actingAs($admin);
        $this->get('/stimulation/stock')->assertOk()->assertSee('Receipt from main warehouse')->assertSee($c->name);
        $this->get('/stimulation/stock?type=load&chemical='.$c->id)->assertOk()->assertSee('Loaded onto package');
        $this->get('/stimulation/chemicals')->assertOk()->assertSee($c->code)->assertSee('Low stock');
        $this->get("/stimulation/chemicals/{$c->id}")->assertOk()->assertSee('H1')->assertSee('Movement history');
        $this->get('/stimulation')->assertOk()->assertSee('Low stock')->assertSee($c->name);
        $this->get("/stimulation/packages/{$this->package->id}")->assertOk()->assertSee('Chemicals on board')->assertSee('H1');
    }

    public function test_request_screens_over_http(): void
    {
        $assistant = $this->person('assistant_operator');
        $sup = $this->person('supervisor');
        $c = $this->chemical();
        $this->actingAs($assistant)->get('/stimulation/requests/create')->assertOk();
        $this->actingAs($this->person('helper'))->get('/stimulation/requests/create')->assertForbidden();
        $this->actingAs($assistant)->post('/stimulation/requests', ['tower_id' => $this->site->id, 'lines' => [['chemical_id' => $c->id, 'quantity' => 25], ['chemical_id' => '', 'quantity' => '']]])->assertRedirect();
        $this->actingAs($assistant)->post('/stimulation/requests', ['tower_id' => $this->site->id, 'lines' => [['chemical_id' => '', 'quantity' => '']]])->assertSessionHasErrors('lines');
        $req = ChemicalRequest::firstOrFail();
        $this->actingAs($sup)->get('/stimulation/requests')->assertOk()->assertSee($req->request_no);
        $this->actingAs($sup)->get("/stimulation/requests/{$req->id}")->assertOk()->assertSee('Approve');
        $this->actingAs($assistant)->post("/stimulation/requests/{$req->id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($sup)->post("/stimulation/requests/{$req->id}/decision", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $req->fresh()->status);
        $this->actingAs($assistant)->get("/stimulation/requests/{$req->id}")->assertOk()->assertSee('Record delivery');
        $this->actingAs($assistant)->get('/stimulation/stock/create?type=receipt&request_line='.$req->lines->first()->id)->assertOk()->assertSee($req->request_no);
    }

    public function test_demo_seeder_builds_the_chemical_story_once(): void
    {
        $this->seed(StimulationDemoSeeder::class);
        $counts = [Chemical::count(), ChemicalMovement::count(), ChemicalRequest::count()];
        $this->assertGreaterThan(0, $counts[1]);
        $this->assertSame(2, $counts[2]);
        $this->seed(StimulationDemoSeeder::class);
        $this->assertSame($counts, [Chemical::count(), ChemicalMovement::count(), ChemicalRequest::count()]);
        $this->assertGreaterThan(0, $this->stock->lowStock()->count(), 'the demo shows a low-stock alert');
        $this->assertGreaterThan(0, $this->stock->expiring(60)->count(), 'and an expiring batch');
        $this->assertEquals(0.0, round(ChemicalMovement::sum('site_delta') + ChemicalMovement::sum('package_delta') - ChemicalMovement::where('type', 'receipt')->sum('quantity'), 3), 'nothing is created or lost between site and package');
    }
}
