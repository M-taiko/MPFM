<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\OperationTeam;
use App\Models\User;
use App\Services\CoordinationAccess;
use App\Services\OperationsAccess;
use App\Services\QuickOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\InputBag;

class QuickOptionsController extends Controller
{
    private function context(Request $r): array
    {
        return $r->validate(['department_id' => 'nullable|integer|min:1', 'team_id' => 'nullable|integer|min:1', 'oil_field_id' => 'nullable|integer|min:1', 'tower_id' => 'nullable|integer|min:1']);
    }

    public function create(Request $r, string $kind, QuickOptions $catalog)
    {
        $context = $this->context($r);
        $catalog->authorize($r->user(), $kind, $context);
        if (! empty($context['team_id'])) {
            $context['department_id'] = OperationTeam::findOrFail($context['team_id'])->department_id;
        }
        $action = match ($kind) {
            'field' => route('oil_fields.store'),'tower' => route('towers.store'),'well' => route('oil_strings.store'),'unit' => route('test_vessels.store'),default => route('quick_options.store', $kind)
        };

        return response()->view('quick-options.form', ['kind' => $kind, 'label' => QuickOptions::LABELS[$kind], 'fields' => $catalog->fields($kind, $context), 'context' => $context, 'action' => $action])->header('Cache-Control', 'private, no-store');
    }

    public function options(Request $r, string $kind, QuickOptions $catalog)
    {
        $context = $this->context($r);
        $r->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:10000', 'selected' => 'nullable|integer|min:1']);
        abort_unless(isset(QuickOptions::LABELS[$kind]), 404);
        $user = $r->user();
        $access = app(CoordinationAccess::class);
        if (isset(QuickOptions::MODELS[$kind])) {
            $class = QuickOptions::MODELS[$kind];
            abort_unless($user->can('viewAny', $class), 403);
            $q = $class::query();
            if ($kind === 'unit') {
                $q->accessibleTo($user);
            }
            if ($kind === 'tower' && ! empty($context['oil_field_id'])) {
                $q->where('oil_field_id', $context['oil_field_id']);
            }
            if ($kind === 'well' && ! empty($context['tower_id'])) {
                $q->where('tower_id', $context['tower_id']);
            }
        } elseif ($kind === 'department') {
            $q = Department::active();
            if (! $user->isStrictAdmin()) {
                $q->whereIn('id', $access->departmentIds($user));
            }
        } elseif ($kind === 'supervisor') {
            $dept = Department::active()->findOrFail($context['department_id'] ?? 0);
            abort_unless($access->department($user, $dept->id), 403);
            $q = User::whereHas('appointments', fn ($q) => $q->where('department_id', $dept->id)->where('job', 'supervisor'));
            if (! $access->coordinates($user, $dept->id)) {
                $q->whereKey($user->id);
            }
        } elseif ($kind === 'team') {
            abort_unless($access->enter($user), 403);
            $q = OperationTeam::whereNull('archived_at')->whereIn('department_id', $access->departmentIds($user));
            if (! empty($context['department_id'])) {
                $q->where('department_id', $context['department_id']);
            }
            if (! $user->isStrictAdmin()) {
                $q->where(fn ($q) => $q->where('supervisor_id', $user->id)->orWhereIn('department_id', $user->appointments()->where('job', 'coordinator')->select('department_id')));
            }
        } elseif ($kind === 'account') {
            $catalog->authorize($user, $kind, $context);
            $q = User::whereDoesntHave('teamMemberships', fn ($q) => $q->whereNull('released_at'))->whereDoesntHave('appointments', fn ($q) => $q->whereIn('job', ['supervisor', 'coordinator']))->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', array_merge(config('operations.office_roles'), ['full_access', 'mpfm_supervisor', 'department_supervisor', 'department_manager', 'supervisor'])));
        } else {
            abort_unless($user->isStrictAdmin(), 403);
            $q = match ($kind) {
                'user' => User::query(),'role' => Role::where('guard_name', 'web'),'permission' => Permission::where('guard_name', 'web')
            };
        }
        $selected = $r->filled('selected') ? (clone $q)->whereKey($r->selected)->first() : null;
        if ($r->filled('q')) {
            $q->where('name', 'like', '%'.$r->q.'%');
        }
        $items = $q->orderBy('name')->paginate(30);
        $rows = $items->getCollection();
        if ($selected) {
            $rows = $rows->prepend($selected)->unique('id')->values();
        }
        $options = $rows->map(function ($model) use ($catalog, $kind, $context) {
            $o = $catalog->result($model, $kind);
            if ($kind === 'supervisor') {
                $o['meta']['department_id'] = (int) $context['department_id'];
            }

            return $o;
        });

        return response()->json(['options' => $options, 'more' => $items->hasMorePages()])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $r, string $kind, QuickOptions $catalog, OperationsAccess $audit)
    {
        $context = $this->context($r);
        $catalog->authorize($r->user(), $kind, $context);
        abort_if(isset(QuickOptions::MODELS[$kind]), 404);
        $options = DB::transaction(function () use ($r, $kind, $catalog, $audit, $context) {
            if ($kind === 'department') {
                $d = $r->validate(['name' => 'required|string|max:255', 'code' => 'required|alpha_dash|max:40|unique:departments,code', 'description' => 'nullable|string|max:3000']);
                $model = Department::create($d + ['is_active' => true]);
            } elseif (in_array($kind, ['role', 'permission'])) {
                $table = $kind === 'role' ? 'roles' : 'permissions';
                $d = $r->validate(['name' => ['required', 'string', 'max:255', Rule::unique($table)->where('guard_name', 'web')]]);
                $class = $kind === 'role' ? Role::class : Permission::class;
                $model = $class::create($d + ['guard_name' => 'web']);
            } elseif (in_array($kind, ['account', 'user', 'supervisor'])) {
                if ($kind === 'supervisor') {
                    $d = $r->validate(['department_id' => ['required', Rule::exists('departments', 'id')->whereNull('deleted_at')->where('is_active', true)], 'user_ids' => 'nullable|array|max:20', 'user_ids.*' => 'integer|distinct|exists:users,id']);
                } else {
                    $d = [];
                }
                $ids = $d['user_ids'] ?? [];
                if (! $ids) {
                    $data = $r->validate(['name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:12|confirmed']);
                    $deptId = $d['department_id'] ?? ($context['department_id'] ?? null);
                    if (! empty($context['team_id'])) {
                        $deptId = OperationTeam::findOrFail($context['team_id'])->department_id;
                    }
                    if ($deptId) {
                        Department::active()->findOrFail($deptId);
                    }
                    if (! $r->user()->isStrictAdmin()) {
                        abort_unless($deptId && app(CoordinationAccess::class)->department($r->user(), $deptId), 403);
                    }
                    $model = User::create($data + ['department_id' => $deptId]);
                    $ids = [$model->id];
                }
                if ($kind === 'supervisor') {
                    foreach ($ids as $id) {
                        $copy = $r->duplicate(null, ['user_id' => $id, 'department_id' => $d['department_id'], 'job' => 'supervisor']);
                        $copy->setJson(new InputBag(['user_id' => $id, 'department_id' => $d['department_id'], 'job' => 'supervisor']));
                        app(TeamsController::class)->appointment($copy, $audit);
                    }

                    return User::whereIn('id', $ids)->get()->map(function ($user) use ($catalog, $d) {
                        $o = $catalog->result($user, 'supervisor');
                        $o['meta']['department_id'] = (int) $d['department_id'];

                        return $o;
                    })->all();
                }
            } elseif ($kind === 'team') {
                $d = $r->validate(['operator_ids' => 'nullable|array|max:20', 'operator_ids.*' => 'integer|distinct|exists:users,id', 'assistant_ids' => 'nullable|array|max:20', 'assistant_ids.*' => 'integer|distinct|exists:users,id', 'capabilities' => 'required|array|min:1', 'capabilities.*' => Rule::in(array_keys(config('operations.capabilities')))]);
                $r->headers->set('X-Quick-Option', 'team');
                $response = app(TeamsController::class)->store($r, $audit);
                $teamId = $response->getData(true)['option']['id'];
                $model = OperationTeam::findOrFail($teamId);
                foreach (['operator_ids' => 'operator', 'assistant_ids' => 'assistant_operator'] as $key => $job) {
                    foreach ($d[$key] ?? [] as $id) {
                        $copy = $r->duplicate(null, ['user_id' => $id, 'job' => $job, 'capabilities' => $d['capabilities']]);
                        $copy->setJson(new InputBag(['user_id' => $id, 'job' => $job, 'capabilities' => $d['capabilities']]));
                        app(TeamsController::class)->member($copy, $model, $audit);
                    }
                }
            } else {
                abort(404);
            }
            $audit->audit($r->user(), 'quick_option.created', $kind, $model->id, ['department_id' => $model->department_id ?? null]);

            return [$catalog->result($model, $kind)];
        }, 3);

        return response()->json(['option' => $options[0], 'options' => $options], 201);
    }
}
