<?php

namespace App\Domains\Wireline\Services;

use App\Models\OilString;
use App\Models\WirelineGaugeRun;
use App\Models\WirelineOperation;
use Carbon\Carbon;

class WirelineOverview
{
    public const SURVEY_INTERVAL_DAYS = 180;

    public function build(): array
    {
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $perMonth = $months->map(fn ($m) => WirelineOperation::where('operation_date', '>=', $m)->where('operation_date', '<', $m->copy()->addMonth())->count());
        $latest = WirelineOperation::where('operation_type', 'memory_gauge')->where('status', 'completed')->selectRaw('oil_string_id, MAX(operation_date) as last_date')->groupBy('oil_string_id');
        $overdue = OilString::active()->leftJoinSub($latest, 'survey', fn ($j) => $j->on('survey.oil_string_id', '=', 'oil_strings.id'))->where(fn ($q) => $q->whereNull('survey.last_date')->orWhere('survey.last_date', '<', now()->subDays(self::SURVEY_INTERVAL_DAYS)->toDateString()));
        $count = (clone $overdue)->count();
        $wells = $overdue->select('oil_strings.*', 'survey.last_date')->with('tower.oilField')->orderBy('survey.last_date')->orderBy('oil_strings.id')->limit(10)->get();

        return ['stats' => ['total' => WirelineOperation::count(), 'month' => WirelineOperation::where('operation_date', '>=', now()->startOfMonth())->count(), 'completed' => WirelineOperation::where('status', 'completed')->count(), 'open' => WirelineOperation::whereIn('status', ['planned', 'in_progress'])->count(), 'runs' => WirelineGaugeRun::count(), 'wells' => WirelineOperation::distinct()->count('oil_string_id')],
            'byType' => WirelineOperation::selectRaw('operation_type, COUNT(*) as aggregate')->groupBy('operation_type')->pluck('aggregate', 'operation_type'),
            'monthLabels' => $months->map->format('M y')->all(), 'perMonth' => $perMonth->all(),
            'recent' => WirelineOperation::with('oilString')->orderByDesc('operation_date')->orderByDesc('id')->limit(8)->get(),
            'runs' => WirelineGaugeRun::with('operation.oilString')->whereHas('operation')->orderByDesc('started_at')->limit(8)->get(),
            'overdue' => $wells->map(fn ($w) => ['well' => $w, 'last' => $w->last_date, 'days' => $w->last_date ? (int) Carbon::parse($w->last_date)->diffInDays(now()) : null]), 'overdueCount' => $count];
    }
}
