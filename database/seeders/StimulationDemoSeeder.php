<?php

namespace Database\Seeders;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Packages\Models\PackageDeployment;
use App\Domains\Packages\Services\PackageTeams;
use App\Domains\Stimulation\Models\Chemical;
use App\Domains\Stimulation\Models\ChemicalMovement;
use App\Domains\Stimulation\Models\PackageStimulationEquipment;
use App\Domains\Stimulation\Models\StimulationEquipment;
use App\Domains\Stimulation\Models\StimulationOperation;
use App\Domains\Stimulation\Services\ChemicalRequestService;
use App\Domains\Stimulation\Services\ChemicalStockService;
use App\Domains\Stimulation\Services\OperationWorkflow;
use App\Domains\Stimulation\Services\PumpingData;
use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\OilString;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

/**
 * Demo logins + a small realistic stimulation fleet. Local / testing only; safe to run repeatedly.
 *
 *   php artisan db:seed --class=StimulationDemoSeeder
 */
class StimulationDemoSeeder extends Seeder
{
    public const PASSWORD = '123456789';
    public const JOBS = ['department_admin', 'supervisor', 'operator', 'assistant_operator', 'helper'];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo account seeders are disabled outside local/testing.');
        }

        DB::transaction(function () {
            $dept = Department::firstOrCreate(['code' => 'STIMULATION'], ['name' => 'Stimulation', 'is_active' => true, 'display_order' => 8]);

            $users = [];
            foreach (self::JOBS as $job) {
                $u = User::firstOrNew(['email' => 'demo.stim.'.$job.'@example.invalid']);
                $u->forceFill(['name' => 'Demo Stim '.ucwords(str_replace('_', ' ', $job)), 'department_id' => $dept->id, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now(), 'remember_token' => null])->save();
                $u->syncRoles([]); // jobs are scoped appointments, never global roles
                DepartmentAppointment::updateOrCreate(['user_id' => $u->id, 'department_id' => $dept->id], ['job' => $job]);
                $users[$job] = $u;
            }

            $equipment = [];
            foreach ($this->fleet() as $row) {
                [$code, $attrs] = $row;
                $equipment[$code] = StimulationEquipment::updateOrCreate(['code' => $code], $attrs + ['created_by' => $users['department_admin']->id]);
            }

            $a = EquipmentPackage::updateOrCreate(['code' => 'STM-PKG-01'], ['department_id' => $dept->id, 'name' => 'Acid Spread 1', 'status' => 'available', 'notes' => 'Matrix acidizing and acid wash spread.']);
            $b = EquipmentPackage::updateOrCreate(['code' => 'STM-PKG-02'], ['department_id' => $dept->id, 'name' => 'Nitrogen & Coiled Tubing Spread', 'status' => 'available', 'notes' => 'N2 lift and coiled-tubing cleanout spread (crew pending).']);

            $this->allocate($a, ['STM-PU-01', 'STM-PU-02', 'STM-AT-01', 'STM-BL-01', 'STM-CS-01', 'STM-MF-01', 'STM-DV-01'], $equipment, $users['department_admin']);
            $this->allocate($b, ['STM-NU-01', 'STM-CT-01', 'STM-PU-03'], $equipment, $users['department_admin']);

            foreach (['supervisor', 'operator', 'assistant_operator', 'helper'] as $job) {
                if (! PackageAssignment::where('equipment_package_id', $a->id)->where('user_id', $users[$job]->id)->whereNull('ends_at')->exists()) {
                    PackageAssignment::create(['equipment_package_id' => $a->id, 'user_id' => $users[$job]->id, 'job' => $job, 'starts_at' => now()->subDays(10), 'reason' => 'Demo crew', 'approved_by' => $users['department_admin']->id]);
                }
            }
            app(PackageTeams::class)->sync($a);

            $tower = Tower::query()->orderBy('id')->first();
            if ($tower && ! $a->deployments()->exists()) {
                PackageDeployment::create(['equipment_package_id' => $a->id, 'tower_id' => $tower->id, 'environment' => 'offshore', 'starts_at' => now()->subDays(5), 'notes' => 'Demo deployment', 'created_by' => $users['department_admin']->id]);
            }

            if ($tower) {
                $this->seedChemicals($users, $a, $tower);
            }

            $this->seedOperations($users, $a, $b);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->info('Stimulation demo ready. Logins: demo.stim.{department_admin|supervisor|operator|assistant_operator|helper}@example.invalid / '.self::PASSWORD);
    }

    private function allocate(EquipmentPackage $package, array $codes, array $equipment, User $by): void
    {
        foreach ($codes as $code) {
            $e = $equipment[$code];
            if (! PackageStimulationEquipment::where('stimulation_equipment_id', $e->id)->whereNull('ends_at')->exists()) {
                PackageStimulationEquipment::create(['equipment_package_id' => $package->id, 'stimulation_equipment_id' => $e->id, 'starts_at' => now()->subDays(30), 'created_by' => $by->id]);
            }
        }
    }

    private function fleet(): array
    {
        $in = fn (int $days) => now()->addDays($days)->toDateString();
        $ok = ['status' => 'active', 'certificate_expires_on' => $in(210), 'last_inspection_on' => $in(-60), 'next_inspection_on' => $in(120)];

        return [
            ['STM-PU-01', $ok + ['name' => 'Pumping unit 1', 'equipment_type' => 'pump_unit', 'manufacturer' => 'Halliburton', 'equipment_model' => 'HT-400', 'serial_number' => 'HT4-2019-0481', 'rated_hhp' => 2500, 'max_pressure_psi' => 15000, 'max_rate_bpm' => 20, 'year_built' => 2019, 'certificate_no' => 'CRT-PU-0481', 'specs' => ['Plunger size' => '3.5 in', 'Engine' => 'CAT C32']]],
            ['STM-PU-02', ['certificate_expires_on' => $in(20)] + $ok + ['name' => 'Pumping unit 2', 'equipment_type' => 'pump_unit', 'manufacturer' => 'Halliburton', 'equipment_model' => 'HT-400', 'serial_number' => 'HT4-2019-0482', 'rated_hhp' => 2500, 'max_pressure_psi' => 15000, 'max_rate_bpm' => 20, 'year_built' => 2019, 'certificate_no' => 'CRT-PU-0482', 'certificate_expires_on' => $in(20)]],
            ['STM-PU-03', $ok + ['name' => 'Pumping unit 3', 'equipment_type' => 'pump_unit', 'manufacturer' => 'SPM', 'equipment_model' => 'QWS-2500', 'serial_number' => 'SPM-2021-1177', 'rated_hhp' => 2500, 'max_pressure_psi' => 15000, 'max_rate_bpm' => 18, 'year_built' => 2021, 'certificate_no' => 'CRT-PU-1177']],
            ['STM-AT-01', $ok + ['name' => 'Acid tank 1', 'equipment_type' => 'acid_tank', 'manufacturer' => 'Tanksmith', 'equipment_model' => 'AT-120', 'serial_number' => 'TS-AT-3340', 'capacity' => 120, 'capacity_unit' => 'bbl', 'max_pressure_psi' => 50, 'year_built' => 2018, 'certificate_no' => 'CRT-AT-3340']],
            ['STM-AT-02', ['name' => 'Acid tank 2', 'equipment_type' => 'acid_tank', 'manufacturer' => 'Tanksmith', 'equipment_model' => 'AT-120', 'serial_number' => 'TS-AT-3341', 'capacity' => 120, 'capacity_unit' => 'bbl', 'max_pressure_psi' => 50, 'year_built' => 2018, 'status' => 'maintenance', 'certificate_no' => 'CRT-AT-3341', 'certificate_expires_on' => $in(-12), 'next_inspection_on' => $in(-12), 'notes' => 'Rubber lining under repair.']],
            ['STM-BL-01', $ok + ['name' => 'Blender 1', 'equipment_type' => 'blender', 'manufacturer' => 'Kerui', 'equipment_model' => 'BL-60', 'serial_number' => 'KR-BL-7710', 'capacity' => 60, 'capacity_unit' => 'bpm', 'max_rate_bpm' => 60, 'year_built' => 2020, 'certificate_no' => 'CRT-BL-7710']],
            ['STM-NU-01', $ok + ['name' => 'Nitrogen unit 1', 'equipment_type' => 'nitrogen_unit', 'manufacturer' => 'Linde', 'equipment_model' => 'N2-2400', 'serial_number' => 'LN-N2-0912', 'capacity' => 2400, 'capacity_unit' => 'scf/min', 'max_pressure_psi' => 10000, 'year_built' => 2017, 'certificate_no' => 'CRT-N2-0912']],
            ['STM-CT-01', $ok + ['name' => 'Coiled tubing unit 1', 'equipment_type' => 'coiled_tubing', 'manufacturer' => 'NOV', 'equipment_model' => 'CT-1.75', 'serial_number' => 'NOV-CT-5521', 'capacity' => 4500, 'capacity_unit' => 'm', 'max_pressure_psi' => 10000, 'year_built' => 2016, 'certificate_no' => 'CRT-CT-5521', 'specs' => ['Coil OD' => '1.75 in', 'Injector pull' => '60,000 lbf']]],
            ['STM-CS-01', $ok + ['name' => 'Chemical additive skid', 'equipment_type' => 'chemical_skid', 'manufacturer' => 'Baker Hughes', 'equipment_model' => 'CS-500', 'serial_number' => 'BH-CS-2204', 'capacity' => 500, 'capacity_unit' => 'gal', 'year_built' => 2020, 'certificate_no' => 'CRT-CS-2204']],
            ['STM-MF-01', $ok + ['name' => 'Treating iron manifold', 'equipment_type' => 'manifold', 'manufacturer' => 'FMC', 'equipment_model' => 'MF-15K', 'serial_number' => 'FMC-MF-0099', 'max_pressure_psi' => 15000, 'year_built' => 2018, 'certificate_no' => 'CRT-MF-0099']],
            ['STM-DV-01', $ok + ['name' => 'Data acquisition van', 'equipment_type' => 'data_van', 'manufacturer' => 'Pason', 'equipment_model' => 'DV-2', 'serial_number' => 'PS-DV-4410', 'year_built' => 2021, 'certificate_no' => 'CRT-DV-4410']],
        ];
    }

    /** Chemicals catalogue, a few receipts / one load, and two requests — only when the ledger is still empty. */
    private function seedChemicals(array $users, EquipmentPackage $package, Tower $site): void
    {
        $catalogue = [
            ['CHM-HCL15', 'Hydrochloric acid 15%', 'acid', 'bbl', '15% HCl', 'Corrosive, class 8', 150],
            ['CHM-HCL28', 'Hydrochloric acid 28%', 'acid', 'bbl', '28% HCl', 'Corrosive, class 8', 100],
            ['CHM-MUD', 'Mud acid (12:3 HCl:HF)', 'acid', 'bbl', '12% HCl + 3% HF', 'Corrosive / toxic, class 8', 60],
            ['CHM-INH', 'Corrosion inhibitor', 'inhibitor', 'gal', null, 'Flammable, class 3', 300],
            ['CHM-FE', 'Iron control agent', 'inhibitor', 'gal', null, null, 120],
            ['CHM-SURF', 'Non-emulsifier surfactant', 'surfactant', 'gal', null, null, 100],
            ['CHM-EGMBE', 'Mutual solvent (EGMBE)', 'solvent', 'gal', null, 'Flammable, class 3', 150],
            ['CHM-DIV', 'Diverter (benzoic acid flakes)', 'diverter', 'kg', null, null, 500],
        ];
        $chem = [];
        foreach ($catalogue as [$code, $name, $cat, $unit, $conc, $haz, $reorder]) {
            $chem[$code] = Chemical::updateOrCreate(['code' => $code], ['name' => $name, 'category' => $cat, 'unit' => $unit, 'concentration' => $conc, 'hazard_class' => $haz, 'reorder_level' => $reorder, 'is_active' => true, 'created_by' => $users['department_admin']->id]);
        }
        if (ChemicalMovement::exists()) {
            return;
        }

        $admin = $users['department_admin'];
        $stock = app(ChemicalStockService::class);
        $when = now()->subDays(12);
        $in = fn (int $d) => now()->addDays($d);
        // [code, qty, batch, expires in days, note ref]
        foreach ([
            ['CHM-HCL15', 480, 'HCL15-2611', 240, 'DN-77120'], ['CHM-HCL28', 160, 'HCL28-2610', 300, 'DN-77120'], ['CHM-MUD', 90, 'MUD-2609', 180, 'DN-77121'],
            ['CHM-INH', 320, 'INH-2608', 365, 'DN-77122'], ['CHM-FE', 260, 'FE-2608', 400, 'DN-77122'], ['CHM-SURF', 240, 'SRF-2607', 25, 'DN-77123'],
            ['CHM-EGMBE', 300, 'EG-2611', 500, 'DN-77123'], ['CHM-DIV', 800, 'DIV-2606', 700, 'DN-77124'],
        ] as [$code, $qty, $batch, $days, $ref]) {
            $stock->receive($admin, $chem[$code], $site, $qty, $batch, $in($days), $when, $ref, 'Central Store — Abu Dhabi');
        }
        // A second, newer batch of surfactant: the 25-day batch is used first (oldest expiry first).
        $stock->receive($admin, $chem['CHM-SURF'], $site, 120, 'SRF-2611', $in(400), $when->copy()->addDays(3), 'DN-77201', 'Central Store — Abu Dhabi');

        foreach ([['CHM-HCL15', 220], ['CHM-INH', 200], ['CHM-SURF', 90], ['CHM-EGMBE', 80], ['CHM-FE', 60]] as [$code, $qty]) {
            $stock->load($users['operator'], $chem[$code], $site, $package, $qty, now()->subDays(4), 'Loaded for the planned acid job');
        }
        $stock->returnToSite($users['operator'], $chem['CHM-INH'], $package, 30, now()->subDays(1), 'Unused after pre-job check');

        $svc = app(ChemicalRequestService::class);
        $r1 = $svc->create($users['operator'], $site, $package, now()->addDays(10), 'Restock for the next matrix job', [['chemical_id' => $chem['CHM-INH']->id, 'quantity' => 300], ['chemical_id' => $chem['CHM-HCL28']->id, 'quantity' => 120]]);
        $svc->decide($users['supervisor'], $r1, true, null);
        $line = $r1->lines()->where('chemical_id', $chem['CHM-INH']->id)->first();
        $stock->receive($admin, $chem['CHM-INH'], $site, 100, 'INH-2612', $in(380), now()->subDay(), 'DN-77310', 'Central Store — Abu Dhabi', $line);
        $svc->create($users['assistant_operator'], $site, null, now()->addDays(20), 'Spare diverter for the spread', [['chemical_id' => $chem['CHM-DIV']->id, 'quantity' => 400]]);
    }

    /** Four jobs that walk the whole life cycle with realistic pumping records. Runs only when no job exists yet. */
    private function seedOperations(array $users, EquipmentPackage $a, EquipmentPackage $b): void
    {
        if (StimulationOperation::exists()) {
            return;
        }
        $wells = OilString::orderBy('id')->get();
        $w1 = $wells->firstWhere('name', 'ZK-100/1') ?? $wells->first();
        $w2 = $wells->firstWhere('name', 'ZK-101/1') ?? $wells->skip(1)->first() ?? $w1;
        if (! $w1) {
            return;
        }
        mt_srand(42);
        $wf = app(OperationWorkflow::class);
        $pd = app(PumpingData::class);
        $stock = app(ChemicalStockService::class);
        $op = $users['operator'];
        $sup = $users['supervisor'];
        $chem = Chemical::pluck('id', 'code');
        $matrix = fn ($well, $objective) => [
            ['operation_type' => 'matrix_acidizing', 'oil_string_id' => $well->id, 'equipment_package_id' => $a->id, 'objective' => $objective, 'formation' => 'Arab-D', 'interval_top_m' => 2450, 'interval_bottom_m' => 2480,
                'max_treating_pressure_psi' => 3000, 'design_rate_bpm' => 4, 'displacement_volume_bbl' => 38, 'planned_date' => now()->toDateString()],
            [
                ['name' => 'Pre-flush', 'stage_type' => 'preflush', 'fluid' => '3% NH4Cl brine', 'planned_volume_bbl' => 45, 'planned_rate_bpm' => 2.5],
                ['name' => 'Main acid', 'stage_type' => 'acid', 'fluid' => '15% HCl + additives', 'chemical_id' => $chem['CHM-HCL15'], 'planned_volume_bbl' => 100, 'planned_rate_bpm' => 3.5, 'planned_max_pressure_psi' => 2800],
                ['name' => 'Diverter', 'stage_type' => 'diverter', 'fluid' => 'Benzoic acid flakes slurry', 'chemical_id' => $chem['CHM-DIV'], 'planned_volume_bbl' => 30, 'planned_rate_bpm' => 3],
                ['name' => 'Main acid (2)', 'stage_type' => 'acid', 'fluid' => '15% HCl + additives', 'chemical_id' => $chem['CHM-HCL15'], 'planned_volume_bbl' => 100, 'planned_rate_bpm' => 4],
                ['name' => 'Over-flush', 'stage_type' => 'overflush', 'fluid' => '3% NH4Cl brine', 'planned_volume_bbl' => 50, 'planned_rate_bpm' => 3],
            ],
        ];
        // [stage index, minutes, rate from, rate to, pressure from, pressure to] — one reading every 3 minutes
        $phases = [[0, 18, 2.0, 3.0, 1800, 2150], [1, 30, 3.0, 4.0, 2250, 1900], [2, 9, 3.0, 3.0, 1900, 3040], [3, 24, 4.0, 4.2, 2450, 1850], [4, 18, 4.0, 2.0, 1950, 1500], [4, 12, 0, 0, 1400, 1050]];
        $record = function ($operation, Carbon $start, array $phases) use ($pd, $op) {
            $stages = $operation->stages()->get()->values();
            $t = $start->copy();
            foreach ($phases as [$si, $min, $r0, $r1, $p0, $p1]) {
                $n = max(1, intdiv($min, 3));
                for ($k = 1; $k <= $n; $k++) {
                    $f = $k / $n;
                    $t = $t->copy()->addMinutes(3);
                    $pd->add($op, $operation, ['recorded_at' => $t, 'stimulation_stage_id' => $stages[$si]->id,
                        'rate_bpm' => round($r0 + ($r1 - $r0) * $f, 2), 'treating_pressure_psi' => round($p0 + ($p1 - $p0) * $f + mt_rand(-25, 25))]);
                }
            }
        };

        // 1) An older job, fully done: approved and evaluated.
        [$data, $stages] = $matrix($w2, 'Restore injectivity after a workover (formation damage suspected).');
        $done = $wf->create($op, $data, $stages);
        $wf->start($op, $done, now()->subDays(9));
        $record($done, now()->subDays(9), $phases);
        $wf->complete($op, $done, 'Job went to plan. Diverter produced a clear pressure response; no losses.');
        $wf->approve($sup, $done, 'Good job. Pressure stayed within limits.');
        $wf->evaluate($sup, $done, ['pre_oil_rate' => 120, 'post_oil_rate' => 205, 'pre_water_cut' => 14, 'post_water_cut' => 16, 'pre_gas_rate' => 1.2, 'post_gas_rate' => 2.1, 'skin_before' => 8.5, 'skin_after' => -0.5, 'pi_before' => 0.45, 'pi_after' => 0.9, 'evaluation_notes' => 'Post-job well test confirms a clear improvement; skin removed.']);

        // 2) Finished two days ago, waiting for the supervisor — with chemicals used and one pressure spike over the limit.
        [$data, $stages] = $matrix($w1, 'Matrix acid job on the lower zone after declining rates.');
        $waiting = $wf->create($op, $data, $stages);
        $wf->start($op, $waiting, now()->subHours(30));
        $record($waiting, now()->subHours(30), $phases);
        foreach ([['CHM-HCL15', 200], ['CHM-INH', 90], ['CHM-SURF', 40], ['CHM-EGMBE', 50], ['CHM-FE', 30]] as [$code, $qty]) {
            $stock->consume($op, $waiting, Chemical::where('code', $code)->first(), $qty, now()->subHours(24), 'Used in the acid stages');
        }
        $wf->complete($op, $waiting, 'Pressure touched 3,040 psi during diversion (limit 3,000) for one reading; rate was cut and it came back. Acid and diverter volumes close to plan.');

        // 3) Running right now: a nitrogen kick-off.
        $n2 = $wf->create($op, ['operation_type' => 'n2_lift', 'oil_string_id' => $w2->id, 'equipment_package_id' => $b->id, 'objective' => 'Kick the well off after the acid job.', 'max_treating_pressure_psi' => 4000, 'design_rate_bpm' => 1500, 'displacement_volume_bbl' => 60, 'planned_date' => now()->toDateString()],
            [['name' => 'Nitrogen injection', 'stage_type' => 'nitrogen', 'fluid' => 'Nitrogen', 'planned_volume_bbl' => 80, 'planned_rate_bpm' => 2]]);
        $wf->start($op, $n2, now()->subMinutes(45));
        $stage = $n2->stages()->first();
        $t = now()->subMinutes(45);
        for ($k = 1; $k <= 12; $k++) {
            $t = $t->copy()->addMinutes(3);
            $pd->add($op, $n2, ['recorded_at' => $t, 'stimulation_stage_id' => $stage->id, 'rate_bpm' => round(1.2 + 0.8 * min(1, $k / 4), 2), 'treating_pressure_psi' => 900 + $k * 120 + mt_rand(-20, 20)]);
        }

        // 4) Planned for next week.
        $data = ['operation_type' => 'scale_squeeze', 'oil_string_id' => $w1->id, 'equipment_package_id' => $a->id, 'objective' => 'Scale inhibitor squeeze to protect the upper completion.', 'max_treating_pressure_psi' => 2500, 'planned_date' => now()->addDays(7)->toDateString()];
        $wf->create($op, $data, collect(StimulationOperation::TYPES['scale_squeeze'][4])->map(fn ($s) => ['name' => $s[0], 'stage_type' => $s[1]])->all());
    }
}
