<?php

namespace App\Domains\Packages\Services;

use App\Models\User;
use App\Notifications\WorkAssignmentChanged;
use Illuminate\Support\Facades\DB;

class PackageAlerts
{
    public function send(array $ids, string $title, string $message, ?string $url = null): void
    {
        foreach (User::whereIn('id', array_unique(array_filter($ids)))->get() as $user) {
            $user->notifyNow(new WorkAssignmentChanged(['type' => 'info', 'event' => 'package_operations', 'title' => $title, 'message' => $message, 'url' => $url ?? route('my_work.index')]));
            DB::table('user_work_revisions')->insertOrIgnore(['user_id' => $user->id, 'version' => 0, 'updated_at' => now()]);
            DB::table('user_work_revisions')->where('user_id', $user->id)->increment('version', 1, ['updated_at' => now()]);
        }
    }

    public function admins(int $department): array
    {
        return User::whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin']))->orWhereHas('appointments', fn ($q) => $q->where('department_id', $department)->where('job', 'department_admin'))->pluck('id')->all();
    }
}
