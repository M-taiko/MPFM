<?php

namespace App\Services;

use App\Domains\Task\Models\Task;
use App\Models\PlanTask;
use App\Models\User;

class ImportTaskAccess
{
    public function check(User $user, array $data): void
    {
        $supervisor = $user->isStrictAdmin() || $user->supervises('MPFM');
        if (! empty($data['task_id'])) {
            $task = PlanTask::findOrFail($data['task_id']);
            abort_unless($supervisor || $task->isAssignedTo($user->id), 403);
        }
        if (! empty($data['new_task_id'])) {
            $task = Task::findOrFail($data['new_task_id']);
            abort_unless($supervisor || $task->isAssignedTo($user->id), 403);
        }
    }
}
