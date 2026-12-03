<?php

namespace App\Http\Controllers;

use App\Models\MonthlyPlan;
use App\Models\PlanTask;
use App\Models\User;
use App\Services\WorkAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MPFMSupervisorController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Dashboard for MPFM Supervisor
     */
    public function dashboard()
    {
        return redirect()->route('dept.dashboard', ['code' => 'MPFM']);
    }

    /**
     * Review plan (MPFM Supervisor reviews Job Officer's plan)
     */
    public function reviewPlan(MonthlyPlan $monthlyPlan)
    {
        if ($monthlyPlan->status !== 'under_review') {
            return back()->with('error', 'This plan is not under review.');
        }

        $monthlyPlan->load(['creator', 'tasks.towerModel', 'tasks.operator']);
        $operators = User::role('operator')->get();

        return view('supervisor.review_plan', compact('monthlyPlan', 'operators'));
    }

    /**
     * Approve plan and activate it
     */
    public function approvePlan(Request $request, MonthlyPlan $monthlyPlan)
    {
        if ($monthlyPlan->status !== 'under_review') {
            return back()->with('error', 'Only plans under review can be approved.');
        }

        try {
            $monthlyPlan->update([
                'status' => 'active',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            // TODO: Send notification to Job Officer

            return redirect()
                ->route('supervisor.dashboard')
                ->with('success', 'Plan approved and activated successfully.');

        } catch (\Exception $e) {
            return back()->with('error', 'Failed to approve plan: '.$e->getMessage());
        }
    }

    /**
     * Reject plan
     */
    public function rejectPlan(Request $request, MonthlyPlan $monthlyPlan)
    {
        if ($monthlyPlan->status !== 'under_review') {
            return back()->with('error', 'Only plans under review can be rejected.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        try {
            $monthlyPlan->update([
                'status' => 'rejected',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'rejection_reason' => $request->rejection_reason,
            ]);

            // TODO: Send notification to Job Officer

            return redirect()
                ->route('supervisor.dashboard')
                ->with('success', 'Plan rejected. Job Officer has been notified.');

        } catch (\Exception $e) {
            return back()->with('error', 'Failed to reject plan: '.$e->getMessage());
        }
    }

    /**
     * Assign operator to a task
     */
    public function assignOperator(Request $request, PlanTask $planTask)
    {
        $d = $request->validate(['operator_id' => 'required|integer|exists:users,id']);
        app(WorkAssignmentService::class)->people($request->user(), 'legacy', $planTask->id, [(int) $d['operator_id']], (int) $d['operator_id']);

        return back()->with('success', 'Operator assigned.');
    }

    /**
     * Bulk assign operator to multiple tasks
     */
    public function bulkAssignOperator(Request $request)
    {
        $d = $request->validate(['task_ids' => 'required|array|min:1|max:100', 'task_ids.*' => 'integer|distinct|exists:plan_tasks,id', 'operator_id' => 'required|integer|exists:users,id']);
        DB::transaction(function () use ($d, $request) {
            foreach ($d['task_ids'] as $id) {
                app(WorkAssignmentService::class)->people($request->user(), 'legacy', $id, [(int) $d['operator_id']], (int) $d['operator_id']);
            }
        });

        return back()->with('success', 'Operators assigned.');
    }

    /**
     * Update task details (change priority, date, etc.)
     */
    public function updateTask(Request $request, PlanTask $planTask)
    {
        app(WorkAssignmentService::class)->standalone('legacy', $planTask->id);
        $request->validate([
            'scheduled_date' => 'nullable|date',
            'priority' => 'nullable|in:normal,high,top',
            'supervisor_remarks' => 'nullable|string',
        ]);

        try {
            $planTask->update($request->only([
                'scheduled_date',
                'priority',
                'supervisor_remarks',
            ]));

            return back()->with('success', 'Task updated successfully.');

        } catch (\Exception $e) {
            return back()->with('error', 'Failed to update task: '.$e->getMessage());
        }
    }

    /**
     * View all tasks for assignment
     */
    public function assignmentView(MonthlyPlan $monthlyPlan)
    {
        if (! in_array($monthlyPlan->status, ['under_review', 'active'])) {
            return back()->with('error', 'Cannot assign tasks for this plan.');
        }

        $monthlyPlan->load(['tasks.operator', 'tasks.towerModel']);
        $operators = User::role('operator')->get();

        // Group tasks by tower for easier assignment
        $tasksByTower = $monthlyPlan->tasks->groupBy('tower');

        return view('supervisor.assign_tasks', compact('monthlyPlan', 'operators', 'tasksByTower'));
    }

    /**
     * Monitor progress of active plans
     */
    public function monitorProgress(MonthlyPlan $monthlyPlan)
    {
        return redirect()->route('monthly-plans.show', $monthlyPlan);
    }

    /**
     * Assign task to operator
     */
    public function assignTask(Request $request, PlanTask $task)
    {
        $d = $request->validate(['operator_ids' => 'required|array|min:1|max:20', 'operator_ids.*' => 'integer|distinct|exists:users,id', 'primary_operator_id' => 'required|integer|exists:users,id']);
        app(WorkAssignmentService::class)->people($request->user(), 'legacy', $task->id, $d['operator_ids'], (int) $d['primary_operator_id']);

        return back()->with('success', 'Task crew assigned.');
    }

    /**
     * Add a single operator to an existing task
     */
    public function addOperatorToTask(Request $request, PlanTask $task)
    {
        $d = $request->validate(['operator_id' => 'required|integer|exists:users,id']);
        DB::transaction(function () use ($task, $d, $request) {
            $task = PlanTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $ids = $task->operators()->pluck('users.id')->push((int) $d['operator_id'])->unique()->all();
            app(WorkAssignmentService::class)->people($request->user(), 'legacy', $task->id, $ids, $task->assigned_operator_id ?: $ids[0]);
        });

        return back()->with('success', 'Operator added.');
    }

    /**
     * Remove an operator from a task
     */
    public function removeOperatorFromTask(Request $request, PlanTask $task)
    {
        $d = $request->validate(['operator_id' => 'required|integer|exists:users,id']);
        DB::transaction(function () use ($task, $d, $request) {
            $task = PlanTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $ids = $task->operators()->where('users.id', '!=', $d['operator_id'])->pluck('users.id')->all();
            $primary = in_array($task->assigned_operator_id, $ids) ? $task->assigned_operator_id : ($ids[0] ?? null);
            app(WorkAssignmentService::class)->people($request->user(), 'legacy', $task->id, $ids, $primary);
        });

        return back()->with('success','Operator removed.');
    }
}
