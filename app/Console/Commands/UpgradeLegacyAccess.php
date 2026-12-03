<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\DepartmentAppointment;
use App\Models\User;
use Illuminate\Console\Command;

class UpgradeLegacyAccess extends Command
{
    protected $signature = 'access:upgrade-legacy {--apply : Create only appointments implied by existing roles and department}';

    protected $description = 'Preview or migrate existing supervisor roles into department appointments';

    public function handle(): int
    {
        $count = 0;
        User::with('roles')->chunkById(100, function ($users) use (&$count) {
            foreach ($users as $user) {
                $dept = null;
                if ($user->hasRole('mpfm_supervisor')) {
                    $dept = Department::where('code', 'MPFM')->first();
                } elseif ($user->hasRole('department_supervisor') && $user->department_id) {
                    $dept = Department::find($user->department_id);
                }if (! $dept || DepartmentAppointment::where('user_id', $user->id)->where('department_id', $dept->id)->exists()) {
                    continue;
                }
                $count++;
                $this->line('User #'.$user->id.' -> '.$dept->code.' supervisor');
                if ($this->option('apply')) {
                    DepartmentAppointment::firstOrCreate(['user_id' => $user->id, 'department_id' => $dept->id], ['job' => 'supervisor']);
                }
            }
        });
        $this->info(($this->option('apply') ? 'Migrated ' : 'Preview: ').$count.' appointments. Teams and other department permissions require explicit assignment.');

        return self::SUCCESS;
    }
}
