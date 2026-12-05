<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WorkAssignment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['context_snapshot' => 'array', 'members_snapshot' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'ended_at' => 'datetime'];

    public function team()
    {
        return $this->belongsTo(OperationTeam::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function members()
    {
        return $this->hasMany(WorkAssignmentMember::class);
    }

    public function scopeOpenWork($query)
    {
        $legacyDeleted = Schema::hasColumn('plan_tasks', 'deleted_at');

        return $query->where(function ($q) use ($legacyDeleted) {
            $q->where(fn ($q) => $q->where('source', 'task')->whereExists(fn ($s) => $s->selectRaw('1')->from('tasks')->whereColumn('tasks.id', 'work_assignments.source_id')->whereNull('tasks.deleted_at')->where('tasks.state', '!=', 'completed')))
                ->orWhere(fn ($q) => $q->where('source', 'legacy')->whereExists(fn ($s) => $s->selectRaw('1')->from('plan_tasks')->whereColumn('plan_tasks.id', 'work_assignments.source_id')->where('plan_tasks.state', '!=', 'completed')->where(fn ($c) => $c->whereNull('completion_status')->orWhere('completion_status', '!=', 'completed'))->when($legacyDeleted, fn ($s) => $s->whereNull('plan_tasks.deleted_at'))))
                ->orWhere(fn ($q) => $q->where('source', 'well_test')->whereExists(fn ($s) => $s->selectRaw('1')->from('tv_test_request_wells as w')->join('tv_test_requests as r', 'r.id', '=', 'w.tv_test_request_id')->whereColumn('w.id', 'work_assignments.source_id')->whereNull('r.deleted_at')->whereIn('r.status', ['open', 'in_progress'])->whereIn('w.status', ['pending', 'in_progress', 'rejected', 'submitted'])));
        });
    }
}
