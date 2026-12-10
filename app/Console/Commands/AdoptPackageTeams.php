<?php

namespace App\Console\Commands;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Services\PackageRoster;
use App\Domains\Packages\Services\PackageTeams;
use App\Models\OperationTeam;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdoptPackageTeams extends Command
{
    protected $signature = 'packages:adopt-teams {--actor= : Super administrator ID} {--apply : Apply the migration; otherwise list candidate teams}';

    protected $description = 'Adopt legacy active teams into equipment packages without changing task or team IDs';

    public function handle(): int
    {
        $teams = OperationTeam::whereNull('equipment_package_id')->whereNull('archived_at')->with(['supervisor', 'activeMembers.user'])->orderBy('id')->get();
        if (! $this->option('apply')) {
            $this->table(['Team ID', 'Name', 'Department', 'Crew'], $teams->map(fn ($t) => [$t->id, $t->name, $t->department_id, $t->activeMembers->count() + 1])->all());

            return self::SUCCESS;
        }
        $actor = User::find($this->option('actor'));
        if (! $actor?->isStrictAdmin()) {
            $this->error('Choose a super administrator with --actor.');

            return self::FAILURE;
        }
        $failed = 0;
        foreach ($teams as $team) {
            try {
                DB::transaction(function () use ($team, $actor) {
                    $team = OperationTeam::whereKey($team->id)->lockForUpdate()->firstOrFail();
                    if ($team->equipment_package_id) {
                        return;
                    }$members = $team->activeMembers()->with('user')->get();
                    $package = EquipmentPackage::create(['department_id' => $team->department_id, 'name' => $team->name, 'code' => 'TEAM-'.$team->id]);
                    $team->update(['equipment_package_id' => $package->id]);
                    $roster = app(PackageRoster::class);
                    $roster->assign($actor, $package, $team->supervisor, 'supervisor', now(), null, 'Migrated existing department team');
                    foreach ($members as $member) {
                        $member->user->appointments()->firstOrCreate(['department_id' => $team->department_id], ['job' => $member->job]);
                        $a = $roster->assign($actor, $package, $member->user, $member->job, now(), null, 'Migrated existing department team');
                        $a->update(['capabilities' => $member->capabilities]);
                    }app(PackageTeams::class)->sync($package);
                }, 3);
                $this->info('Adopted team #'.$team->id);
            } catch (\Throwable $e) {
                $failed++;
                $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->join(' ') : $e->getMessage();
                $this->warn('Team #'.$team->id.' left unchanged: '.$message);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
