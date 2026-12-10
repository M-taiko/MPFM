<?php

namespace App\Domains\WellTesting\Services;

use App\Models\TVTestRequestWell;
use App\Models\User;
use App\Services\OperationsAccess;

class LiveTestWorkspace
{
    public function data(TVTestRequestWell $well, User $user): array
    {
        $access = app(OperationsAccess::class);
        $open = in_array($well->request->status, ['open', 'in_progress']) && in_array($well->status, ['pending', 'in_progress', 'rejected']);
        $report=$well->testVesselTest;
        $steps = $well->chokeSteps()->withCount('readings')->orderBy('started_at')->get();
        $simulations = $well->simulations()->latest('id')->limit(10)->get();

        return ['id' => $well->id, 'name' => $well->oilString?->name, 'status' => $well->status,
            'finished_at'=>$well->measurements_finished_at?->toIso8601String(),'can_finish'=>$open && !$well->measurements_finished_at && $access->execute($user,$well,'prepare_report'),
            'finish_url'=>route('well_testing.finish',$well),'analysis_url'=>route('well_testing.analyze',$well),
            'report'=>$report ? ['id'=>$report->id,'status'=>$report->status,'notes'=>$report->notes,'review_notes'=>$report->review_notes,'selection'=>$report->reading_selection,'can_review'=>$user->can('review',$report),'approve_url'=>route('tv_tests.approve',$report),'reject_url'=>route('tv_tests.reject',$report)] : null,
            'can_record' => $open && $access->execute($user, $well), 'can_simulate' => $open && $access->execute($user, $well, 'simulate'), 'can_report' => $open && (bool)$well->measurements_finished_at && $access->execute($user, $well, 'prepare_report'),
            'start_url' => route('well_testing.begin', $well), 'step_url' => route('well_testing.steps.store', $well), 'simulate_url' => route('well_testing.simulate', $well), 'report_url' => route('well_testing.report', $well),
            'results_url' => route('well_testing.results', $well), 'overview_url' => route('well_testing.show', ['well' => $well->id, 'overview' => 1]),
            'steps' => $steps->map(fn ($s) => ['id' => $s->id, 'well_id' => $well->id, 'label' => $s->label, 'choke_64ths' => $s->choke_64ths, 'started_at' => $s->started_at->timezone(config('well_testing.timezone'))->format('Y-m-d H:i'), 'ended_at' => $s->ended_at?->timezone(config('well_testing.timezone'))->format('Y-m-d H:i'), 'readings' => $s->readings_count, 'finish_url' => route('well_testing.steps.finish', [$well, $s])])->values(),
            'simulations' => $simulations->map(fn ($s) => ['id' => $s->id, 'results' => $s->results, 'created_at' => $s->created_at->timezone(config('well_testing.timezone'))->format('d M H:i')])->values()];
    }
}
