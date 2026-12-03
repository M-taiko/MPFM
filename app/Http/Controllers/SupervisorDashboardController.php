<?php

namespace App\Http\Controllers;

use App\Models\DailyPlan;
use App\Services\DailyPlanService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SupervisorDashboardController extends Controller
{
    protected $dailyPlanService;

    public function __construct(DailyPlanService $dailyPlanService)
    {
        $this->dailyPlanService = $dailyPlanService;
        $this->middleware('auth');
    }

    /**
     * Supervisor main dashboard
     */
    public function index()
    {
        return redirect()->route('dashboard', ['view'=>'supervisor']);
    }

    /**
     * Plan calendar view
     */
    public function calendar(Request $request)
    {
        return redirect()->route('monthly-plans.index')->with('info', 'Planning is now managed from Monthly Plans.');
    }
}
