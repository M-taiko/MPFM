<?php

namespace App\Http\Controllers;

use App\Domains\Packages\Models\CrewChangeRequest;
use App\Domains\Packages\Services\PackageAccess;
use App\Models\PlanTask;
use App\Services\CoordinationAccess;
use App\Services\MyWork;
use App\Services\WorkspaceFeed;
use App\Support\MultiFilters;
use Illuminate\Http\Request;

class MyWorkController extends Controller
{
    public function index(Request $request, MyWork $work)
    {
        $workVersion = app(WorkspaceFeed::class)->workVersion($request->user());
        $filters = $request->validate(['scope' => 'nullable|in:mine,team', 'status' => ['nullable', MultiFilters::rule(['active', 'today', 'overdue', 'review', 'closed', 'all'])], 'department' => ['nullable', MultiFilters::rule(null, 60)], 'q' => 'nullable|string|max:100', 'well_id' => 'nullable|integer|min:1', 'view' => 'nullable|in:tasks,wells']);
        $scope = $filters['scope'] ?? 'mine';
        $user = $request->user();
        $supervised = $work->supervisedDepartments($user);
        abort_if($scope === 'team' && ! $supervised, 403);
        $base = $work->filtered($user, $filters);
        $today = now(config('well_testing.timezone', 'Asia/Dubai'))->toDateString();
        $counts = array_map('intval', (array) (clone $base)->selectRaw('SUM(CASE WHEN finished=0 THEN 1 ELSE 0 END) as active, SUM(CASE WHEN finished=0 AND ((coordinated_start_at IS NOT NULL AND coordinated_start_at>=? AND coordinated_start_at<?) OR (coordinated_start_at IS NULL AND DATE(scheduled_at)=?)) THEN 1 ELSE 0 END) as today, SUM(CASE WHEN finished=0 AND DATE(due_at)<? THEN 1 ELSE 0 END) as overdue, SUM(CASE WHEN finished=0 AND awaiting_review=1 THEN 1 ELSE 0 END) as review, COUNT(DISTINCT CASE WHEN finished=0 THEN well_id ELSE NULL END) as wells', [now(config('well_testing.timezone', 'Asia/Dubai'))->startOfDay()->utc()->format('Y-m-d H:i:s'), now(config('well_testing.timezone', 'Asia/Dubai'))->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s'), $today, $today])->first());
        $status = $filters['status'] ?? 'active';
        $items = $work->status(clone $base, $status)->orderBy('finished')->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at')->orderBy('kind')->orderBy('record_id')->orderBy('well_id')->paginate(25, ['*'], 'work_page')->withQueryString();
        $items->through(function ($row) use ($work) {
            $row->url = $work->url($row);

            return $row;
        });
        $wells = $work->status(clone $base, $status)->whereNotNull('well_id')->select('well_id', 'well', 'field', 'site')->selectRaw('COUNT(*) as assignments')->groupBy('well_id', 'well', 'field', 'site')->orderBy('well')->paginate(12, ['*'], 'wells_page')->withQueryString();
        $departments = $work->query($user, $scope)->select('department_code', 'department')->distinct()->orderBy('department')->get();

        $packageCards = collect();
        $crewApprovals = collect();
        if (config('packages.enabled')) {
            $access = app(PackageAccess::class);
            $packageCards = $access->visible($user)->with('department')->orderBy('name')->limit(12)->get();
            $crewApprovals = CrewChangeRequest::with(['package', 'person'])->where('status', 'pending')->whereHas('package', fn ($q) => $q->whereIn('department_id', $access->departmentIds($user)))->where('requested_by', '!=', $user->id)->oldest()->limit(10)->get();
        }
        $data = compact('packageCards', 'crewApprovals', 'items', 'wells', 'counts', 'departments', 'scope', 'supervised', 'status', 'workVersion');
        $workHtml = view('my-work.content', $data)->render();
        $workFingerprint = hash('sha256', $workHtml);
        if ($request->header('X-My-Work-Refresh') === '1') {
            return response()->json(['viewer_id' => (int) $user->id, 'html' => $workHtml, 'fingerprint' => $workFingerprint, 'work_version' => $workVersion])->header('Cache-Control', 'private, no-store');
        }

        return response()->view('my-work.index', $data + compact('workHtml', 'workFingerprint'))->header('Cache-Control', 'private, no-store');
    }

    public function legacy(Request $request, PlanTask $task, MyWork $work)
    {
        abort_if($task->getRawOriginal('deleted_at') !== null, 404);
        abort_unless(app(CoordinationAccess::class)->department($request->user(), (int) $task->department_id) || $task->isAssignedTo($request->user()->id) || $task->surveillance_supervisor_id == $request->user()->id || in_array($task->department_id, $work->supervisedDepartments($request->user())), 403);
        $task->load(['department', 'oilString', 'towerModel.oilField', 'mpfmTest']);

        return view('my-work.legacy', compact('task'));
    }
}
