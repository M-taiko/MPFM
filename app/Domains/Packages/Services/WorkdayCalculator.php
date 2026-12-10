<?php

namespace App\Domains\Packages\Services;

use App\Domains\Packages\Models\ApprovedWorkday;
use App\Domains\Packages\Models\PackageAssignment;
use App\Domains\Packages\Models\PackageAttendance;
use App\Domains\Packages\Models\WorkdayPolicy;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkdayCalculator
{
    public function calculate(PackageAssignment $assignment, string $date): array
    {
        $policy = WorkdayPolicy::where('department_id', $assignment->package->department_id)->whereDate('effective_on', '<=', $date)->latest('effective_on')->first();
        if (! $policy) {
            throw ValidationException::withMessages(['policy' => 'Define a workday policy effective on this date first.']);
        }
        $start = Carbon::parse($date, $policy->timezone)->startOfDay()->utc();
        $end = $start->copy()->timezone($policy->timezone)->addDay()->utc();
        $from = $assignment->starts_at->max($start);
        $to = $assignment->ends_at?->min($end) ?? $end;
        if ($from->gte($to)) {
            throw ValidationException::withMessages(['work_date' => 'Date is outside this assignment.']);
        }
        $attendance = PackageAttendance::where('package_assignment_id', $assignment->id)->whereDate('work_date', $date)->first();
        if ($policy->basis === 'attendance' && ! $attendance) {
            throw ValidationException::withMessages(['attendance' => 'Record attendance before approving this day.']);
        }
        $category = $attendance?->category ?? 'work';
        $overlap = $from->diffInSeconds($to) / $start->diffInSeconds($end);
        $fraction = $policy->basis === 'attendance' ? min((float) $attendance->fraction, $overlap) : ($policy->partial_day === 'full' ? 1 : $overlap);
        $factor = match ($category) {
            'work' => 1,'travel' => (float) $policy->travel_factor,'standby' => (float) $policy->standby_factor,'leave','absent' => 0,default => throw ValidationException::withMessages(['category' => 'Unknown attendance category.'])
        };

        return ['policy_id' => $policy->id, 'basis' => $policy->basis, 'timezone' => $policy->timezone, 'category' => $category, 'fraction' => $fraction, 'factor' => $factor, 'days' => round($fraction * $factor, 2), 'assignment_start' => $assignment->starts_at->toIso8601String(), 'assignment_end' => $assignment->ends_at?->toIso8601String()];
    }

    public function approve(User $actor, PackageAssignment $assignment, string $date): ApprovedWorkday
    {
        abort_unless(app(PackageAccess::class)->admin($actor, $assignment->package->department_id), 403);

        return DB::transaction(function () use ($actor, $assignment, $date) {
            User::whereKey($assignment->user_id)->lockForUpdate()->firstOrFail();
            $assignment = PackageAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if (ApprovedWorkday::where('package_assignment_id', $assignment->id)->whereDate('work_date', $date)->exists()) {
                throw ValidationException::withMessages(['work_date' => 'This assignment already has an approved entry for this date.']);
            }
            $data = $this->calculate($assignment, $date);
            $already = (float) ApprovedWorkday::where('user_id', $assignment->user_id)->whereDate('work_date', $date)->sum('days');
            if ($already + $data['days'] > 1.00001) {
                throw ValidationException::withMessages(['work_date' => 'Combined approved package days cannot exceed one day per person. Use prorated partial days for a same-day transfer.']);
            }$row = ApprovedWorkday::create(['package_assignment_id' => $assignment->id, 'user_id' => $assignment->user_id, 'workday_policy_id' => $data['policy_id'], 'work_date' => $date, 'days' => $data['days'], 'calculation' => $data, 'approved_by' => $actor->id]);
            app(OperationsAccess::class)->audit($actor, 'package.workday.approved', 'package', $assignment->equipment_package_id, ['workday_id' => $row->id, 'days' => $data['days']]);

            return $row;
        }, 3);
    }
}
