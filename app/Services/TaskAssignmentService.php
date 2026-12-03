<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PlanTask;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TaskAssignmentService
{
    /**
     * Assign a task to a department (Job Officer action)
     *
     * @throws \Exception
     */
    public function assignToDepartment(
        PlanTask $task,
        int $departmentId,
        User $assignedBy
    ): PlanTask {
        app(WorkAssignmentService::class)->standalone('legacy', $task->id);
        // Validate Job Officer
        if (! $assignedBy->hasRole('job_officer')) {
            throw new \Exception('Only Job Officers can assign tasks to departments.');
        }

        $department = Department::findOrFail($departmentId);

        $task->update([
            'department_id' => $departmentId,
            'assigned_by' => $assignedBy->id,
            'assigned_at' => now(),
        ]);

        Log::info("Task {$task->id} assigned to department {$department->name} by Job Officer {$assignedBy->id}");

        return $task->fresh();
    }

    /**
     * Assign an operator to a task (Department Manager action)
     *
     * Only department managers can assign operators, and they can only assign
     * operators from their own department to tasks in their department.
     *
     * @throws \Exception
     */
    public function assignOperatorToTask(
        PlanTask $task,
        User $operator,
        User $assignedBy,
        bool $isPrimary = true
    ): void {
        DB::transaction(function () use ($task, $operator, $assignedBy, $isPrimary) {
            $task = PlanTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $ids = $task->operators()->pluck('users.id')->push($operator->id)->unique()->all();
            app(WorkAssignmentService::class)->people($assignedBy, 'legacy', $task->id, $ids, $isPrimary ? $operator->id : ($task->assigned_operator_id ?: $ids[0]));
        });
    }

    /**
     * Unassign an operator from a task (Department Manager action)
     *
     * @throws \Exception
     */
    public function unassignOperatorFromTask(
        PlanTask $task,
        User $operator,
        User $unassignedBy
    ): void {
        DB::transaction(function () use ($task, $operator, $unassignedBy) {
            $task = PlanTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $ids = $task->operators()->where('users.id', '!=', $operator->id)->pluck('users.id')->all();
            $primary = in_array($task->assigned_operator_id, $ids) ? $task->assigned_operator_id : ($ids[0] ?? null);
            app(WorkAssignmentService::class)->people($unassignedBy, 'legacy', $task->id, $ids, $primary);
        });
    }

    /**
     * Get available operators for a department
     *
     * Returns all users in the department with operator roles
     */
    public function getAvailableOperators(int $departmentId): Collection
    {
        return User::where('department_id', $departmentId)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['mpfm_operator', 'operator']))
            ->get();
    }

    /**
     * Get available operators for bulk assignment
     *
     * Returns operators grouped by availability/assigned task count
     */
    public function getAvailableOperatorsGrouped(int $departmentId): array
    {
        $operators = $this->getAvailableOperators($departmentId);

        return [
            'all' => $operators,
            'count' => $operators->count(),
        ];
    }

    /**
     * Bulk assign multiple operators to multiple tasks
     *
     * @param  array  $taskIds  array of task IDs
     * @param  array  $operatorIds  array of operator IDs
     * @return array result summary
     *
     * @throws \Exception
     */
    public function bulkAssignOperators(
        array $taskIds,
        array $operatorIds,
        User $assignedBy
    ): array {
        if (! $assignedBy->hasRole('department_manager')) {
            throw new \Exception('Only Department Managers can bulk assign operators.');
        }

        $results = [
            'assigned' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        foreach ($taskIds as $taskId) {
            try {
                $task = PlanTask::findOrFail($taskId);

                // Validate department match
                if ($task->department_id !== $assignedBy->department_id) {
                    $results['failed']++;
                    $results['errors'][] = "Task {$taskId} is in different department";

                    continue;
                }

                // Assign first operator as primary
                foreach ($operatorIds as $index => $operatorId) {
                    $operator = User::findOrFail($operatorId);
                    $this->assignOperatorToTask($task, $operator, $assignedBy, $index === 0);
                    $results['assigned']++;
                }
            } catch (\Exception $e) {
                $results['failed']++;
                $results['errors'][] = "Task {$taskId}: ".$e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Remove all operators from a task
     *
     * @throws \Exception
     */
    public function clearTaskOperators(
        PlanTask $task,
        User $removedBy
    ): void {
        app(WorkAssignmentService::class)->people($removedBy, 'legacy', $task->id, [], null);
    }
}
