<?php

namespace App\Services;

use App\Models\Department;
use App\Models\EquipmentCertificate;
use App\Models\OperationReservation;
use App\Models\TestVessel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OperationsBooking
{
    public function reserve(User $actor, array $data): OperationReservation
    {
        return DB::transaction(function () use ($actor, $data) {
            $kind = $data['kind'] ?? 'work';
            abort_unless(in_array($kind, ['work', 'maintenance']), 422);
            if ($kind === 'maintenance') {
                abort_unless(! empty($data['test_vessel_id']) && empty($data['operator_id']), 422, 'Maintenance requires equipment only.');
            }
            $start = Carbon::parse($data['starts_at']);
            $end = Carbon::parse($data['ends_at']);
            abort_unless($start->gte(now()) && $end->gt($start) && $start->diffInDays($end) <= 31, 422, 'Select a future interval of at most 31 days.');
            $department = Department::active()->findOrFail($data['department_id']);
            abort_unless($actor->supervises($department->code), 403);
            // Lock shared resources in a deterministic order before testing interval overlaps.
            if (! empty($data['operator_id'])) {
                $operator = User::whereKey($data['operator_id'])->lockForUpdate()->firstOrFail();
                if (Schema::hasTable('work_assignments')) {
                    app(WorkAssignmentService::class)->available($operator->id, 'booking', 0, $start->copy()->utc(), $end->copy()->utc());
                }
                abort_unless($operator->departmentCan($department->code, 'record'), 422, 'Select an operator appointed to this department.');
            }
            if (! empty($data['test_vessel_id'])) {
                $equipment = TestVessel::whereKey($data['test_vessel_id'])->lockForUpdate()->firstOrFail();
                abort_unless($kind === 'maintenance' || $equipment->status === 'active', 422, 'Equipment is unavailable.');
                abort_unless($kind === 'maintenance' || EquipmentCertificate::where('test_vessel_id', $equipment->id)->whereDate('issued_on', '<=', $start->toDateString())->whereDate('expires_on', '>=', $end->toDateString())->exists(), 422, 'A calibration certificate covering this reservation is required.');
            }
            $busy = OperationReservation::where('status', 'confirmed')->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->where(function ($q) use ($data) {
                $q->whereRaw('0=1');
                if (! empty($data['operator_id'])) {
                    $q->orWhere('operator_id', $data['operator_id']);
                }if (! empty($data['test_vessel_id'])) {
                    $q->orWhere('test_vessel_id', $data['test_vessel_id']);
                }
            })->exists();
            if ($busy) {
                throw ValidationException::withMessages(['starts_at' => 'This operator or equipment is already reserved during that interval.']);
            }
            $reservation = OperationReservation::create($data + ['user_id' => $actor->id]);
            app(OperationsAccess::class)->audit($actor, 'reservation.created', 'reservation', $reservation->id);

            return $reservation;
        }, 3);
    }
}
