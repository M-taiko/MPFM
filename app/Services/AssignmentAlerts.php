<?php

namespace App\Services;

use App\Domains\Task\Models\Task;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Models\WorkAssignment;
use App\Notifications\WorkAssignmentChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AssignmentAlerts
{
    public function previousPeople(Model $record, string $source): array
    {
        $latest = WorkAssignment::where('source', $source)->where('source_id', $record->id)->whereNull('ended_at')->with('members')->first();
        $ids = $latest?->members->pluck('user_id')->all() ?? [];
        if ($latest) {
            $ids[] = $latest->supervisor_id;
        }
        if ($record instanceof TVTestRequestWell) {
            $ids = array_merge($ids, [$record->supervisor_id, $record->operator_id, $record->assistant_id]);
        } else {
            $ids = array_merge($ids, $record->operators()->pluck('users.id')->all(), [$record instanceof Task ? $record->assigned_to_user_id : $record->assigned_operator_id]);
        }

        return array_values(array_unique(array_map('intval', array_filter($ids))));
    }

    public function deliver(WorkAssignment $assignment, User $actor, array $previous): void
    {
        // Synchronous database writes are intentional: no mail, queue dependency or pre-commit delivery.
        $current = $assignment->members()->pluck('user_id')->push($assignment->supervisor_id)->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $recipients = User::whereIn('id', array_unique(array_merge($previous, $current)))->orderBy('id')->get();
        foreach ($recipients as $recipient) {
            $removed = ! in_array($recipient->id, $current, true);
            $change = $removed ? 'removed' : (in_array($recipient->id, $previous, true) ? 'updated' : 'assigned');
            $title = match ($change) {
                'removed' => 'Assignment handed over','updated' => 'Assignment updated',default => 'New task assignment'
            };
            $message = $removed
                ? $actor->name.' handed over “'.$assignment->title.'”. You are no longer assigned to this work.'
                : $actor->name.' '.($change === 'assigned' ? 'assigned' : 'updated').' “'.$assignment->title.'” for your team '.$assignment->context_snapshot['team_name'].'.';
            $recipient->notifyNow(new WorkAssignmentChanged([
                'type' => $removed ? 'warning' : 'info', 'event' => 'work_assignment_changed', 'change' => $change,
                'title' => $title, 'message' => $message, 'url' => route('my_work.index'),
                'assignment_id' => $assignment->id, 'source' => $assignment->source, 'task_id' => $assignment->source_id,
                'task_title' => $assignment->title, 'department' => $assignment->context_snapshot['department_name'],
            ]));
            DB::table('user_work_revisions')->insertOrIgnore(['user_id' => $recipient->id, 'version' => 0, 'updated_at' => now()]);
            DB::table('user_work_revisions')->where('user_id', $recipient->id)->increment('version', 1, ['updated_at' => now()]);
        }
    }
}
