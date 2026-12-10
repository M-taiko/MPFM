<?php

namespace App\Domains\Packages\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\OperationTeam;
use Illuminate\Support\Facades\DB;

class PackageTeams
{
    public function sync(EquipmentPackage $package): void
    {
        DB::transaction(function () use ($package) {
            $package = EquipmentPackage::whereKey($package->id)->lockForUpdate()->firstOrFail();
            $crew = $package->assignments()->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get();
            $sup = $crew->firstWhere('job', 'supervisor');
            $team = OperationTeam::where('equipment_package_id', $package->id)->first();
            if (! $sup) {
                if ($team) {
                    $team->activeMembers()->update(['released_at' => now()]);
                    $team->update(['archived_at' => now()]);
                }

                return;
            }
            if (! $team) {
                $team = OperationTeam::create(['name' => $package->name, 'department_id' => $package->department_id, 'supervisor_id' => $sup->user_id, 'equipment_package_id' => $package->id]);
            } else {
                $team->update(['name' => $package->name, 'supervisor_id' => $sup->user_id, 'archived_at' => null]);
            }
            $members = $crew->where('job', '!=', 'supervisor');
            $team->activeMembers()->whereNotIn('user_id', $members->pluck('user_id'))->update(['released_at' => now()]);
            foreach ($members as $a) {
                $caps = $a->capabilities ?? ($a->job === 'helper' ? ['view'] : ['view', 'record', 'simulate', 'prepare_report', 'compare']);
                $member = $team->activeMembers()->where('user_id', $a->user_id)->first();
                $data = ['job' => $a->job, 'capabilities' => $caps];
                if ($member) {
                    $member->update($data);
                } else {
                    $team->members()->create($data + ['user_id' => $a->user_id]);
                }
            }
        }, 3);
    }
}
