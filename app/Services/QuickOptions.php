<?php

namespace App\Services;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\OperationTeam;
use App\Models\TestVessel;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class QuickOptions
{
    public const MODELS = ['field' => OilField::class, 'tower' => Tower::class, 'well' => OilString::class, 'unit' => TestVessel::class];

    public const LABELS = ['field' => 'Oil field', 'tower' => 'Tower / site', 'well' => 'Well / string', 'unit' => 'Testing unit', 'department' => 'Department', 'supervisor' => 'Department supervisor', 'team' => 'Team', 'account' => 'Available account', 'user' => 'User account', 'role' => 'Role', 'permission' => 'Permission'];

    public function capabilities(User $user): array
    {
        $result = [];
        foreach (self::LABELS as $kind => $label) {
            $result[$kind] = ['label' => $label, 'allowed' => $this->allowed($user, $kind)];
        }

return $result;
    }

    public function allowed(User $user, string $kind): bool
    {
        if (isset(self::MODELS[$kind])) {
            return Gate::forUser($user)->allows('create', self::MODELS[$kind]);
        }
        if (in_array($kind, ['department', 'supervisor', 'user', 'role', 'permission'])) {
            return $user->isStrictAdmin();
        }

        return in_array($kind, ['team', 'account']) && app(CoordinationAccess::class)->enter($user);
    }

    public function authorize(User $user, string $kind, array $context = []): void
    {
        abort_unless(isset(self::LABELS[$kind]), 404);
        abort_unless($this->allowed($user, $kind), 403);
        if (in_array($kind, ['team', 'account']) && ! $user->isStrictAdmin()) {
            $dept = (int) ($context['department_id'] ?? 0);
            if (! empty($context['team_id'])) {
                $team = OperationTeam::findOrFail($context['team_id']);
                abort_unless(app(CoordinationAccess::class)->team($user, $team), 403);
                abort_if($team->archived_at, 422);
                $dept = $team->department_id;
            }
            if ($dept) {
                abort_unless(app(CoordinationAccess::class)->department($user, $dept), 403);
            }
        }
    }

    public function result(object $model, string $kind): array
    {
        $meta = [];
        if ($kind === 'department') {
            $meta = ['code' => $model->code];
        }
        if (in_array($kind, ['supervisor', 'user', 'account'])) {
            $meta = ['department_id' => $model->department_id];
        }
        if ($kind === 'tower') {
            $meta = ['oil_field_id' => $model->oil_field_id];
        }
        if ($kind === 'well') {
            $meta = ['tower_id' => $model->tower_id];
        }
        if ($kind === 'unit') {
            $meta = ['oil_field_id' => $model->oil_field_id];
        }
        if ($kind === 'team') {
            $model->load('activeMembers.user');
            $meta = ['department_id' => $model->department_id, 'supervisor_id' => $model->supervisor_id, 'url' => route('teams.show', $model), 'members' => $model->activeMembers->map(fn ($m) => ['id' => $m->user_id, 'name' => $m->user->name, 'job' => $m->job, 'record' => in_array('record', $m->capabilities)])->all()];
        }

        return ['id' => (string) $model->id, 'name' => $model->name, 'text' => $model->name, 'meta' => $meta];
    }

    public function fields(string $kind, array $context): array
    {
        $text = fn ($name, $label, $required = true, $type = 'text') => compact('name', 'label', 'required', 'type');
        $select = fn ($name, $label, $entity = null, $choices = null, $multiple = false, $required = true) => ['name' => $name, 'label' => $label, 'type' => 'select', 'entity' => $entity, 'choices' => $choices, 'multiple' => $multiple, 'required' => $required];
        $status = $select('status', 'Status', null, ['active' => 'Active', 'inactive' => 'Inactive', 'maintenance' => 'Maintenance']);
        $identity = [$text('name', 'Name'), $text('code', 'Code')];
        $passwords = [$text('name', 'New account name', false), $text('email', 'Email', false, 'email'), $text('password', 'Password · at least 12 characters', false, 'password'), $text('password_confirmation', 'Confirm password', false, 'password')];

        return match ($kind) {
            'field' => [...$identity, $select('environment', 'Environment', null, ['onshore' => 'Onshore', 'offshore' => 'Offshore', 'nearshore' => 'Nearshore', 'island' => 'Island']), $text('location', 'Location', false), $text('latitude', 'Latitude', false, 'number'), $text('longitude', 'Longitude', false, 'number'), $text('water_depth_m', 'Water depth (m)', false, 'number'), $status, $text('description', 'Description', false, 'textarea')],
            'tower' => [...$identity, $select('oil_field_id', 'Oil field', 'field'), $select('tower_type', 'Site type', null, Tower::TYPES), $status, $text('description', 'Description', false, 'textarea')],
            'well' => [...$identity, $select('tower_id', 'Tower / site', 'tower'), $text('string_number', 'String number', false, 'number'), $status, $text('description', 'Description', false, 'textarea')],
            'unit' => [...$identity, $select('equipment_type', 'Equipment type', null, TestVessel::TYPES), $select('oil_field_id', 'Oil field', 'field', null, false, false), $text('manufacturer', 'Manufacturer', false), $text('equipment_model', 'Model', false), $text('serial_number', 'Serial number', false), $status],
            'department' => [...$identity, $text('description', 'Description', false, 'textarea')],
            'account','user' => $passwords,
            'supervisor' => [$select('department_id', 'Department', 'department'), $select('user_ids', 'Appoint existing accounts', 'user', null, true, false), ...$passwords],
            'team' => [$text('name','Team name'), $select('department_id','Department','department'), $select('supervisor_id','Responsible supervisor','supervisor'), $select('operator_ids','Available operators','account',null,true,false), $select('assistant_ids','Available assistants','account',null,true,false), $select('capabilities','Member capabilities',null,config('operations.capabilities'),true)],
            'role','permission' => [$text('name',self::LABELS[$kind].' name')],
        };
    }
}
