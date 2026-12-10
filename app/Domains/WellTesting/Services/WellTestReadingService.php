<?php

namespace App\Domains\WellTesting\Services;

use App\Models\TVTestReading;
use App\Models\TVTestRequest;
use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Services\OperationsAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WellTestReadingService
{
    public function save(TVTestRequest $request, TVTestRequestWell $well, int $userId, array $data): array
    {
        abort_unless($well->tv_test_request_id == $request->id, 404);

        return DB::transaction(function () use ($request, $well, $userId, $data) {
            // Serialize commits per request, so feed cursors cannot skip a late committed batch.
            $lockedRequest = TVTestRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $lockedWell = $lockedRequest->wells()->whereKey($well->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(OperationsAccess::class)->execute(User::findOrFail($userId), $lockedWell), 403);
            $hash = hash('sha256', json_encode([$well->id, $data['source'], $data['readings'], $data['choke_step_id'] ?? null], JSON_THROW_ON_ERROR));
            $existing = TVTestReading::where('tv_test_request_id', $request->id)->where('batch_id', $data['batch_id'])->first();
            if ($existing) {
                abort_unless($existing->user_id == $userId && hash_equals($existing->payload_hash, $hash), 409, 'This save ID was already used for a different batch.');

                return ['saved' => TVTestReading::where('tv_test_request_id', $request->id)->where('batch_id', $data['batch_id'])->count(), 'replayed' => true];
            }
            if (! in_array($lockedRequest->status, ['open', 'in_progress'], true) || ! in_array($lockedWell->status, ['pending', 'in_progress', 'rejected'], true)) {
                throw ValidationException::withMessages(['readings' => 'This well is closed or under review. New readings cannot be added.']);
            }
            if (! $lockedWell->oilString()->exists()) {
                throw ValidationException::withMessages(['readings' => 'The well is no longer available.']);
            }
            $step = null;
            if (! empty($data['choke_step_id'])) {
                $step = $lockedWell->chokeSteps()->findOrFail($data['choke_step_id']);
                foreach ($data['readings'] as $reading) {
                    $time = Carbon::createFromFormat('Y-m-d H:i:s', $reading['recorded_at'], config('well_testing.timezone'))->utc();
                    if ($time->lt($step->started_at) || ($step->ended_at && $time->gt($step->ended_at))) {
                        throw ValidationException::withMessages(['choke_step_id' => 'Reading time must fall inside the selected choke step.']);
                    }
                }
            }
            $now = now();
            $rows = [];
            foreach ($data['readings'] as $index => $reading) {
                $rows[] = array_merge($reading, [
                    'choke_step_id' => $step?->id, 'api_gravity' => $reading['api_gravity'] ?? null, 'bsw' => $reading['bsw'] ?? null, 'gas_sg' => $reading['gas_sg'] ?? null, 'water_sg' => $reading['water_sg'] ?? null, 'gor' => $reading['gor'] ?? null, 'notes' => $reading['notes'] ?? null,
                    'recorded_at' => Carbon::createFromFormat('Y-m-d H:i:s', $reading['recorded_at'], config('well_testing.timezone'))->utc()->format('Y-m-d H:i:s'),
                    'tv_test_request_id' => $request->id, 'tv_test_request_well_id' => $well->id,
                    'user_id' => $userId, 'batch_id' => $data['batch_id'], 'batch_row' => $index,
                    'payload_hash' => $hash, 'source' => $data['source'], 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            TVTestReading::insert($rows);
            $lockedWell->update(['status' => 'in_progress', 'started_by_user_id' => $lockedWell->started_by_user_id ?? $userId, 'started_at' => $lockedWell->started_at ?? $now]);
            if ($lockedRequest->status === 'open') {
                $lockedRequest->update(['status' => 'in_progress']);
            }

            return ['saved' => count($rows), 'replayed' => false];
        }, 3);
    }
}
