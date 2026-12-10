<?php

namespace App\Services;

use App\Models\User;
use App\Support\MultiFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A read-only, user-scoped work queue. Assignment sources remain authoritative. */
class MyWork
{
    private ?bool $legacySoftDeletes = null;

    private array $departmentsByUser = [];

    public function supervisedDepartments(User $user): array
    {
        if (isset($this->departmentsByUser[$user->id])) {
            return $this->departmentsByUser[$user->id];
        }
        $ids = $user->appointments()->whereIn('job', ['supervisor', 'department_admin'])->whereHas('department', fn ($q) => $q->where('is_active', true))->pluck('department_id')->all();
        $roles = $user->roles->pluck('name');
        if ($roles->contains('mpfm_supervisor')) {
            $ids = array_merge($ids, DB::table('departments')->where('code', 'MPFM')->where('is_active', true)->whereNull('deleted_at')->pluck('id')->all());
        }
        if ($roles->contains('department_manager') && $user->department_id && DB::table('departments')->where('id', $user->department_id)->where('is_active', true)->whereNull('deleted_at')->exists()) {
            $ids[] = $user->department_id;
        }

        return $this->departmentsByUser[$user->id] = array_values(array_unique($ids));
    }

    private function assets(Builder $q, string $well, string $tower): Builder
    {
        return $q->leftJoin('oil_strings as s', $well, '=', 's.id')
            ->leftJoin('towers as tw', fn ($join) => $join->whereRaw('tw.id = COALESCE('.$tower.',s.tower_id)'))->leftJoin('oil_fields as f', 'tw.oil_field_id', '=', 'f.id');
    }

    public function query(User $user, string $scope = 'mine'): Builder
    {
        $id = $user->id;
        $coordination = $scope === 'coordination';
        $departments = $coordination ? app(CoordinationAccess::class)->departmentIds($user) : $this->supervisedDepartments($user);
        $team = $scope === 'team' || $coordination;
        $tasks = $this->assets(DB::table('tasks as t'), 't.oil_string_id', 't.tower_id')->leftJoin('departments as d', 't.department_id', '=', 'd.id')->whereNull('t.deleted_at');
        if ($team) {
            $tasks->whereIn('t.department_id', $departments);
        } else {
            $tasks->where(fn ($q) => $q->where('t.assigned_to_user_id', $id)->orWhereExists(fn ($p) => $p->selectRaw('1')->from('task_operators as a')->whereColumn('a.task_id', 't.id')->where('a.user_id', $id))->when(Schema::hasTable('work_assignments'), fn ($q) => $q->orWhereExists(fn ($a) => $a->selectRaw('1')->from('work_assignments as wa')->whereColumn('wa.source_id', 't.id')->where('wa.source', 'task')->whereNull('wa.ended_at')->where('wa.supervisor_id', $id))));
        }
        $tasks->selectRaw("'task' as kind,t.id as record_id,t.title,COALESCE(d.code,t.task_type,'OTHER') as department_code,COALESCE(d.name,t.task_type,'Other') as department,s.id as well_id,s.name as well,f.name as field,tw.name as site,t.state as status,t.expected_completion_at as scheduled_at,t.expected_completion_at as due_at,CASE WHEN t.state='completed' THEN 1 ELSE 0 END as finished,CASE WHEN t.state IN ('department_reviewed','mpfm_reviewed','surveillance_reviewed') OR EXISTS (SELECT 1 FROM mpfm_tests m WHERE m.id=t.mpfm_test_id AND m.status='submitted' AND m.deleted_at IS NULL) THEN 1 ELSE 0 END as awaiting_review");

        $legacy = $this->assets(DB::table('plan_tasks as l'), 'l.oil_string_id', 'l.tower_id')->leftJoin('departments as d', 'l.department_id', '=', 'd.id');
        if ($this->legacySoftDeletes ??= Schema::hasColumn('plan_tasks', 'deleted_at')) {
            $legacy->whereNull('l.deleted_at');
        }
        if ($team) {
            $legacy->whereIn('l.department_id', $departments);
        } else {
            $legacy->where(fn ($q) => $q->where('l.assigned_operator_id', $id)->orWhere('l.surveillance_supervisor_id', $id)->orWhereExists(fn ($p) => $p->selectRaw('1')->from('legacy_plan_task_operators as a')->whereColumn('a.task_id', 'l.id')->where('a.user_id', $id))->when(Schema::hasTable('work_assignments'), fn ($q) => $q->orWhereExists(fn ($a) => $a->selectRaw('1')->from('work_assignments as wa')->whereColumn('wa.source_id', 'l.id')->where('wa.source', 'legacy')->whereNull('wa.ended_at')->where('wa.supervisor_id', $id))));
        }
        $legacy->selectRaw("'legacy' as kind,l.id as record_id,COALESCE(l.well_full_name,'Plan task') as title,COALESCE(d.code,'MPFM') as department_code,COALESCE(d.name,'MPFM') as department,s.id as well_id,COALESCE(s.name,l.well_full_name) as well,f.name as field,COALESCE(tw.name,l.tower) as site,l.state as status,l.scheduled_date as scheduled_at,COALESCE(l.expected_completion_at,l.scheduled_date) as due_at,CASE WHEN l.state='completed' OR l.completion_status='completed' THEN 1 ELSE 0 END as finished,CASE WHEN l.state IN ('department_reviewed','mpfm_reviewed','surveillance_reviewed') THEN 1 ELSE 0 END as awaiting_review");

        $tests = $this->assets(DB::table('tv_test_request_wells as w')->join('tv_test_requests as r', 'w.tv_test_request_id', '=', 'r.id'), 'w.oil_string_id', 'r.tower_id')->whereNull('r.deleted_at');
        if ($team) {
            if ($coordination && ($user->isStrictAdmin() || app(CoordinationAccess::class)->coordinates($user, (int) DB::table('departments')->where('code', 'WELL_TESTING')->value('id')))) {
                $tests->whereIn(DB::raw("'WELL_TESTING'"), DB::table('departments')->whereIn('id', $departments)->select('code'));
            } else {
                $tests->where('w.supervisor_id', $id);
            }
        } else {
            $tests->where(fn ($q) => $q->where('w.supervisor_id', $id)->orWhere('w.operator_id', $id)->orWhere('w.assistant_id', $id)->orWhereExists(fn ($a) => $a->selectRaw('1')->from('package_assignments as pa')->whereColumn('pa.equipment_package_id', 'r.equipment_package_id')->where('pa.user_id', $id)->where('pa.starts_at', '<=', now())->where(fn ($e) => $e->whereNull('pa.ends_at')->orWhere('pa.ends_at', '>', now()))));
        }
        $tests->selectRaw("'well_test' as kind,w.id as record_id,COALESCE(s.name,'Well test') as title,'WELL_TESTING' as department_code,'Well Testing' as department,s.id as well_id,s.name as well,f.name as field,tw.name as site,w.status,r.test_date as scheduled_at,r.test_date as due_at,CASE WHEN w.status IN ('approved','completed','cancelled') OR r.status IN ('completed','cancelled') THEN 1 ELSE 0 END as finished,CASE WHEN w.status='submitted' THEN 1 ELSE 0 END as awaiting_review");

        $plans = DB::table('mpfm_operational_plans as p')->leftJoin('oil_strings as s', function ($join) {
            $join->whereColumn('s.tower_id', 'p.tower_id');
            // JSON arrays contain well IDs, rather than a second assignment table.
            if (DB::getDriverName() === 'sqlite') {
                $join->whereRaw('EXISTS (SELECT 1 FROM json_each(p.assigned_oil_string_ids) j WHERE CAST(j.value AS INTEGER)=s.id)');
            } else {
                $join->whereRaw("JSON_CONTAINS(p.assigned_oil_string_ids,CAST(s.id AS CHAR),'$')");
            }
        })->leftJoin('towers as tw', 'p.tower_id', '=', 'tw.id')->leftJoin('oil_fields as f', 'p.oil_field_id', '=', 'f.id')->whereNull('p.deleted_at');
        if ($team) {
            $plans->where('p.created_by', $id)->whereIn(DB::raw("'MPFM'"), DB::table('departments')->whereIn('id', $departments)->select('code'));
        } else {
            $plans->where('p.assigned_user_id', $id);
        }
        $plans->selectRaw("'mpfm_plan' as kind,p.id as record_id,p.name as title,'MPFM' as department_code,'MPFM' as department,s.id as well_id,s.name as well,f.name as field,tw.name as site,p.status,p.plan_date as scheduled_at,p.plan_date as due_at,CASE WHEN p.status IN ('completed','cancelled') THEN 1 ELSE 0 END as finished,0 as awaiting_review");

        $bookings = DB::table('operation_reservations as b')->leftJoin('departments as d', 'b.department_id', '=', 'd.id');
        if ($team) {
            $bookings->whereIn('b.department_id', $departments);
        } else {
            $bookings->where('b.operator_id', $id);
        }
        $bookings->selectRaw("'booking' as kind,b.id as record_id,b.title,COALESCE(d.code,'OTHER') as department_code,COALESCE(d.name,'Other') as department,NULL as well_id,NULL as well,NULL as field,NULL as site,CASE WHEN b.status='cancelled' THEN 'cancelled' WHEN b.ends_at < ? THEN 'ended' ELSE b.status END as status,b.starts_at as scheduled_at,b.ends_at as due_at,CASE WHEN b.status IN ('cancelled','completed') OR b.ends_at < ? THEN 1 ELSE 0 END as finished,0 as awaiting_review", [now()->utc()->format('Y-m-d H:i:s'), now()->utc()->format('Y-m-d H:i:s')]);

        $source = DB::query()->fromSub($tasks->unionAll($legacy)->unionAll($tests)->unionAll($plans)->unionAll($bookings), 'source_work');
        $columns = ['kind', 'record_id', 'title', 'department_code', 'department', 'well_id', 'well', 'field', 'site', 'status', 'due_at', 'finished', 'awaiting_review'];
        $source->select(array_map(fn ($column) => 'source_work.'.$column, $columns));
        if (Schema::hasTable('work_assignments')) {
            $source->leftJoin('work_assignments as current_assignment', fn ($j) => $j->on('current_assignment.source', 'source_work.kind')->on('current_assignment.source_id', 'source_work.record_id')->whereNull('current_assignment.ended_at'))
                ->leftJoin('operation_teams as assigned_team', 'assigned_team.id', '=', 'current_assignment.team_id')
                ->leftJoin('users as assigned_supervisor', 'assigned_supervisor.id', '=', 'current_assignment.supervisor_id')
                ->selectRaw('COALESCE(current_assignment.starts_at,source_work.scheduled_at) as scheduled_at,current_assignment.starts_at as coordinated_start_at,current_assignment.ends_at as coordinated_end_at,assigned_team.name as coordinated_team,assigned_supervisor.name as coordinated_supervisor');
        } else {
            $source->selectRaw('source_work.scheduled_at,NULL as coordinated_start_at,NULL as coordinated_end_at,NULL as coordinated_team,NULL as coordinated_supervisor');
        }

        return DB::query()->fromSub($source, 'work');
    }

    public function filtered(User $user, array $filters): Builder
    {
        $q = $this->query($user, $filters['scope'] ?? 'mine');
        if (! empty($filters['well_id'])) {
            $q->where('work.well_id', (int) $filters['well_id']);
        }
        if (! empty($filters['department'])) {
            $q->whereIn('work.department_code', MultiFilters::values($filters['department']));
        }
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $q->where(fn ($s) => $s->where('work.title', 'like', $term)->orWhere('work.well', 'like', $term)->orWhere('work.field', 'like', $term)->orWhere('work.site', 'like', $term));
        }

        return $q;
    }

    public function status(Builder $q, string|array $status): Builder
    {
        if (is_array($status)) {
            $values = MultiFilters::values($status) ?: ['active'];
            if (in_array('all', $values, true)) {
                return $q;
            }

            return $q->where(function ($group) use ($values) {
                foreach ($values as $value) {
                    $group->orWhere(fn ($part) => $this->status($part, $value));
                }
            });
        }
        $today = now(config('well_testing.timezone', 'Asia/Dubai'))->toDateString();

        return match ($status) {
            'today' => $q->where('finished', 0)->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('coordinated_start_at')->where('coordinated_start_at', '>=', now(config('well_testing.timezone', 'Asia/Dubai'))->startOfDay()->utc())->where('coordinated_start_at', '<', now(config('well_testing.timezone', 'Asia/Dubai'))->startOfDay()->addDay()->utc()))->orWhere(fn ($q) => $q->whereNull('coordinated_start_at')->whereDate('scheduled_at', $today))),
            'overdue' => $q->where('finished', 0)->whereDate('due_at', '<', $today),
            'review' => $q->where('finished', 0)->where('awaiting_review', 1),
            'closed' => $q->where('finished', 1),
            'all' => $q,
            default => $q->where('finished', 0),
        };
    }

    public function url(object $row): string
    {
        return match ($row->kind) {
            'task' => route('tasks.show', $row->record_id),
            'legacy' => route('my_work.legacy', $row->record_id),
            'well_test' => route('well_testing.show', $row->record_id),
            'mpfm_plan' => route('mpfm_operational_plans.show', $row->record_id),
            default => route('operations.centre'),
        };
    }
}
