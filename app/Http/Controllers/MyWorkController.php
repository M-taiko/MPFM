<?php

namespace App\Http\Controllers;

use App\Models\PlanTask;
use App\Services\CoordinationAccess;
use App\Services\MyWork;
use Illuminate\Http\Request;

class MyWorkController extends Controller
{
    public function index(Request $request, MyWork $work)
    {
        $filters = $request->validate(['scope' => 'nullable|in:mine,team', 'status' => 'nullable|in:active,today,overdue,review,closed,all', 'department' => 'nullable|string|max:60', 'q' => 'nullable|string|max:100', 'well_id' => 'nullable|integer|min:1', 'view' => 'nullable|in:tasks,wells']);
        $scope = $filters['scope'] ?? 'mine';
        $user = $request->user();
        $supervised = $work->supervisedDepartments($user);
        abort_if($scope === 'team' && ! $supervised, 403);
        $base = $work->filtered($user, $filters);
        $today = now(config('well_testing.timezone', 'Asia/Dubai'))->toDateString();
        $counts = array_map('intval', (array) (clone $base)->selectRaw('SUM(CASE WHEN finished=0 THEN 1 ELSE 0 END) as active, SUM(CASE WHEN finished=0 AND DATE(scheduled_at)=? THEN 1 ELSE 0 END) as today, SUM(CASE WHEN finished=0 AND DATE(due_at)<? THEN 1 ELSE 0 END) as overdue, SUM(CASE WHEN finished=0 AND awaiting_review=1 THEN 1 ELSE 0 END) as review, COUNT(DISTINCT CASE WHEN finished=0 THEN well_id ELSE NULL END) as wells', [$today, $today])->first());
        $status = $filters['status'] ?? 'active';
        $items = $work->status(clone $base, $status)->orderBy('finished')->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at')->orderBy('kind')->orderBy('record_id')->orderBy('well_id')->paginate(25, ['*'], 'work_page')->withQueryString();
        $items->through(function ($row) use ($work) {
            $row->url = $work->url($row);

            return $row;
        });
        $wells = $work->status(clone $base, $status)->whereNotNull('well_id')->select('well_id', 'well', 'field', 'site')->selectRaw('COUNT(*) as assignments')->groupBy('well_id', 'well', 'field', 'site')->orderBy('well')->paginate(12, ['*'], 'wells_page')->withQueryString();
        $departments = $work->query($user, $scope)->select('department_code', 'department')->distinct()->orderBy('department')->get();

        return view('my-work.index', compact('items', 'wells', 'counts', 'departments', 'scope', 'supervised', 'status'));
    }

    public function legacy(Request $request, PlanTask $task, MyWork $work)
    {
        abort_if($task->getRawOriginal('deleted_at') !== null, 404);
        abort_unless(app(CoordinationAccess::class)->department($request->user(), (int) $task->department_id) || $task->isAssignedTo($request->user()->id) || $task->surveillance_supervisor_id == $request->user()->id || in_array($task->department_id, $work->supervisedDepartments($request->user())), 403);
        $task->load(['department', 'oilString', 'towerModel.oilField', 'mpfmTest']);

        return view('my-work.legacy', compact('task'));
    }
}
