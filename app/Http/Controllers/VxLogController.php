<?php

namespace App\Http\Controllers;

use App\Domains\Task\Models\Task as NewTask;
use App\Domains\Task\Services\TaskStateMachine;
use App\Enums\TaskState;
use App\Models\LogImport;
use App\Models\MPFMTest;
use App\Models\OilField;
use App\Models\PlanTask;
use App\Models\User;
use App\Models\WellTest;
use App\Notifications\TaskCompletedNotification;
use App\Notifications\TestUploadedNotification;
use App\Services\LogMeasurementSummary;
use App\Services\MPFMCalculationService;
use App\Services\MPFMChartService;
use App\Services\MPFMDetailedMetricsExtractorService;
use App\Services\MPFMParsingService;
use App\Services\MPFMPreviewService;
use App\Services\MPFMReview;
use App\Services\MPFMValidationService;
use App\Services\OperationsAccess;
use App\Services\ReportHistory;
use App\Services\TaskStateService;
use App\Services\WellTestMpfmSync;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VxLogController extends Controller
{
    protected $calculationService;

    protected $parsingService;

    protected $chartService;

    protected $previewService;

    protected $taskStateService;

    public function __construct(
        MPFMCalculationService $calculationService,
        MPFMParsingService $parsingService,
        MPFMChartService $chartService,
        MPFMPreviewService $previewService,
        TaskStateService $taskStateService
    ) {
        $this->middleware('auth');
        $this->middleware('can:create,App\\Models\\MPFMTest')->only(['showUploadForm', 'processLogFile', 'storeTest']);
        $this->calculationService = $calculationService;
        $this->parsingService = $parsingService;
        $this->chartService = $chartService;
        $this->previewService = $previewService;
        $this->taskStateService = $taskStateService;
    }

    public function showUploadForm(Request $request)
    {
        $taskId = $request->get('task_id');
        $task = null;
        $newTask = null;
        $autoFillData = [];

        if ($taskId) {
            // Try new Task model first, then fall back to PlanTask
            $newTask = NewTask::with(['tower', 'oilString', 'operators', 'monthlyPlan'])->find($taskId);

            if ($newTask) {
                // New-style task: check access
                $isAssigned = $newTask->assigned_to_user_id == auth()->id()
                           || $newTask->operators()->where('user_id', auth()->id())->exists();

                if (! $isAssigned && ! auth()->user()->hasAnyRole(['admin', 'surveillance_supervisor', 'department_supervisor'])) {
                    abort(403, 'Unauthorized access to task');
                }

                // Transition to IN_PROGRESS if still ASSIGNED_TO_DEPARTMENT
                if ($newTask->state->value === 'assigned_to_department') {
                    $sm = app(TaskStateMachine::class);
                    try {
                        $sm->transition($newTask, TaskState::IN_PROGRESS, auth()->user(), 'Started via upload form');
                    } catch (\Exception $e) {
                        // Continue even if transition fails
                    }
                }

                $autoFillData = [
                    'client' => config('app.name', 'Oil Field Management System'),
                    'field' => $newTask->tower?->oilField?->name ?? 'N/A',
                    'well' => $newTask->title ?? ('Task #'.$newTask->id),
                    'wellhead_tower' => $newTask->tower?->name ?? 'N/A',
                    'wellhead_string' => $newTask->oilString?->string_identifier ?? $newTask->oilString?->name ?? 'N/A',
                    'operator' => auth()->user()->name,
                    'test_date' => $newTask->expected_completion_at?->format('Y-m-d') ?? now()->format('Y-m-d'),
                    'mpfm_device' => 'MPFM',
                    'test_type' => 'flow',
                    'expected_oil_rate' => null,
                    'expected_gas_rate' => null,
                    'expected_water_cut' => null,
                    'expected_pressure' => null,
                    'expected_temperature' => null,
                ];
            } else {
                // Legacy PlanTask
                $task = PlanTask::with([
                    'monthlyPlan',
                    'towerModel',
                    'oilString',
                    'operators',
                ])->findOrFail($taskId);

                if (! $task->isAssignedTo(auth()->id())) {
                    abort(403, 'Unauthorized access to task');
                }

                if ($task->completion_status === 'pending') {
                    $task->update(['completion_status' => 'in_progress']);
                }

                $autoFillData = [
                    'client' => config('app.name', 'Oil Field Management System'),
                    'field' => $task->towerModel?->oilField?->name ?? $task->tower ?? 'N/A',
                    'well' => $task->well_full_name ?? $task->well_number ?? $task->towerModel?->well_name ?? 'N/A',
                    'wellhead_tower' => $task->towerModel?->name ?? $task->tower ?? 'N/A',
                    'wellhead_string' => $task->oilString?->string_identifier ?? $task->string_number ?? 'N/A',
                    'operator' => auth()->user()->name,
                    'test_date' => $task->scheduled_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                    'mpfm_device' => $task->mpfm_type ?? $task->category ?? 'MPFM',
                    'test_type' => $task->category ?? 'flow',
                    'expected_oil_rate' => $task->expected_oil_rate ?? $task->production_rate ?? null,
                    'expected_gas_rate' => $task->expected_gas_rate ?? null,
                    'expected_water_cut' => $task->expected_water_cut ?? null,
                    'expected_pressure' => $task->required_whfp ?? null,
                    'expected_temperature' => $task->expected_temperature ?? null,
                ];
            }
        }

        // Dynamic pickers for the manual upload form: field -> tower (well) -> string, operators, clients
        $catalog = OilField::active()
            ->with(['towers' => fn ($q) => $q->active()->orderBy('name')->with(['oilStrings' => fn ($q2) => $q2->active()->orderBy('name')])])
            ->orderBy('name')->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'name' => $f->name,
                'towers' => $f->towers->map(fn ($t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'strings' => $t->oilStrings->map(fn ($st) => ['id' => $st->id, 'name' => $st->name])->values(),
                ])->values(),
            ])->values();

        $operators = User::role(['mpfm_operator', 'operator'])->orderBy('name')->pluck('name')
            ->push(auth()->user()->name)->unique()->values();

        $clients = WellTest::query()->whereNotNull('client')->distinct()->pluck('client')
            ->push(config('app.name', 'Oil Field Management System'))->filter()->unique()->values();

        return view('logs.upload', compact('task', 'newTask', 'autoFillData', 'catalog', 'operators', 'clients'));
    }

    public function processLogFile(Request $request)
    {
        $request->validate([
            'logfile' => 'required|file|max:10240',
            'client' => 'required|string',
            'field' => 'required|string',
            'well' => 'required|string',
            'operator' => 'required|string',
            'test_date' => 'required|date',
            'test_type' => 'nullable|string',
            'wellhead_tower' => 'nullable|string',
            'wellhead_string' => 'nullable|string',
            'choke_size' => 'nullable|string',
            'upstream_choke' => 'nullable|string',
            'downstream_choke' => 'nullable|string',
            'task_id' => 'nullable|exists:plan_tasks,id',
            'new_task_id' => 'nullable|exists:tasks,id',
        ]);

        // Validate file extension
        $file = $request->file('logfile');
        $allowedExtensions = ['txt', 'vxlog', 'log', 'csv'];
        $fileExtension = strtolower($file->getClientOriginalExtension());
        if (! in_array($fileExtension, $allowedExtensions)) {
            return redirect()->back()->withErrors(['logfile' => 'Invalid file type. Allowed: '.implode(', ', $allowedExtensions)]);
        }

        try {
            if (! $file->isValid()) {
                return redirect()->back()->withErrors(['logfile' => 'Invalid file upload']);
            }

            $fileName = (string) Str::uuid().'.'.$file->getClientOriginalExtension();
            $tempFilePath = $file->storeAs('temp', $fileName, 'test_logs');
            $request->session()->put('mpfm_uploads.'.hash('sha256', $tempFilePath), ['path' => $tempFilePath, 'user_id' => $request->user()->id, 'expires_at' => now()->addHours(2)->timestamp]);

            $content = file_get_contents($file->getRealPath());
            $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);
            if ($encoding !== 'UTF-8') {
                $content = mb_convert_encoding($content, 'UTF-8', $encoding);
            }

            $lines = explode("\n", $content);
            $parsedData = $this->parsingService->parseDynamicLog($lines);

            if (empty($parsedData['test_data']['rows'])) {
                return redirect()->back()->with('error', 'The log file could not be parsed or contains no test data.');
            }

            $displayData = $this->prepareDataForDisplay($parsedData, $request);

            $displayData['raw_log_content'] = $content;
            $displayData['temp_file_path'] = $tempFilePath;
            $displayData['filename'] = $file->getClientOriginalName();
            $displayData['task_id'] = $request->input('task_id');
            $displayData['new_task_id'] = $request->input('new_task_id');

            // Transition legacy PlanTask state when file is uploaded
            if ($request->input('task_id')) {
                $task = PlanTask::find($request->input('task_id'));
                if ($task && $task->isAssignedTo(auth()->id())) {
                    try {
                        $this->taskStateService->transition(
                            $task,
                            TaskState::MPFM_REVIEWED,
                            auth()->user(),
                            'Test log file uploaded: '.$file->getClientOriginalName()
                        );
                    } catch (\Exception $e) {
                        \Log::warning('Failed to transition task state: '.$e->getMessage());
                    }
                }
            }

            // Transition new-style Task to DEPARTMENT_REVIEWED when file is uploaded
            if ($request->input('new_task_id')) {
                $newTask = NewTask::find($request->input('new_task_id'));
                if ($newTask) {
                    $sm = app(TaskStateMachine::class);
                    try {
                        if ($newTask->state->value === 'in_progress') {
                            $sm->transition($newTask, TaskState::DEPARTMENT_REVIEWED, auth()->user(),
                                'Test log uploaded: '.$file->getClientOriginalName());
                        }
                    } catch (\Exception $e) {
                        \Log::warning('Failed to transition new task state: '.$e->getMessage());
                    }
                }
            }

            return view('logs.results', $displayData);

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred: '.$e->getMessage());
        }
    }

    private function prepareDataForDisplay($parsedData, $request)
    {
        $rows = $parsedData['test_data']['rows'];
        if (empty($rows)) {
            return [];
        }

        $columns = array_keys($rows[0]);
        $timeColumn = 'Date & Time';

        $averages = $this->calculationService->calculateStandardizedMetrics($rows);
        $ratesChartData = $this->chartService->prepareRatesChartData($columns, $rows, $timeColumn);
        $gorChartData = $this->chartService->prepareGorChartData($columns, $rows, $timeColumn);
        $fullAverageRow = $this->chartService->prepareFullAverageRow($parsedData);

        $startTime = $this->parseDateTimeSafe($rows[0][$timeColumn] ?? null, Carbon::today());
        $endTime = $this->parseDateTimeSafe(end($rows)[$timeColumn] ?? null, Carbon::today());

        return [
            'summary' => [
                'client' => $request->input('client', 'N/A'),
                'field' => $request->input('field', 'N/A'),
                'well' => $request->input('well', 'N/A'),
                'operator' => $request->input('operator', 'N/A'), // تمت إضافته
                'test_date' => $request->input('test_date'), // تمت إضافته
                'test_type' => $request->input('test_type', 'N/A'), // تمت إضافته
                'wellhead_tower' => $request->input('wellhead_tower', ''),
                'wellhead_string' => $request->input('wellhead_string', ''),
                'choke_size' => $request->input('choke_size', 'N/A'),
                'upstream_choke' => $request->input('upstream_choke', 'N/A'),
                'downstream_choke' => $request->input('downstream_choke', 'N/A'),
                'start_time' => $startTime,
                'end_time' => $endTime,
            ],
            'averages' => $averages,
            'rates_chart_data' => $ratesChartData,
            'gor_chart_data' => $gorChartData,
            'parsed_data' => $parsedData,
            'full_average_row' => $fullAverageRow,
        ];
    }

    public function storeTest(Request $request)
    {
        $request->validate([
            'summary' => 'required|string',
            'averages' => 'required|string',
            'parsed_data' => 'required|string',
            'temp_file_path' => 'required|string',
            'filename' => 'required|string',
            'task_id' => 'nullable|exists:plan_tasks,id',
            'new_task_id' => 'nullable|exists:tasks,id',
        ]);

        $data = $request->all();
        $tempFilePath = $data['temp_file_path'];
        $upload = $request->session()->get('mpfm_uploads.'.hash('sha256', $tempFilePath));
        abort_unless(is_array($upload) && $upload['path'] === $tempFilePath && $upload['user_id'] === $request->user()->id && $upload['expires_at'] >= now()->timestamp, 403, 'Upload a fresh log file using your own session.');
        if ($request->filled('task_id')) {
            $task = PlanTask::findOrFail($request->input('task_id'));
            abort_unless($task->isAssignedTo($request->user()->id) || $request->user()->hasAnyRole(['admin', 'mpfm_supervisor']), 403);
        }
        if ($request->filled('new_task_id')) {
            $task = NewTask::findOrFail($request->input('new_task_id'));
            abort_unless($task->assigned_to_user_id == $request->user()->id || $task->operators()->where('user_id', $request->user()->id)->exists() || $request->user()->hasAnyRole(['admin', 'mpfm_supervisor']), 403);
        }

        if (! empty($upload['import_id'])) {
            $import = LogImport::where('user_id', $request->user()->id)->findOrFail($upload['import_id']);
            if ($import->well_test_id) {
                return redirect()->route('well_tests.show', $import->well_test_id);
            }
            abort_unless($import->status === 'completed' && $import->path === $tempFilePath, 409);
            $canonical = json_decode(Storage::disk('test_logs')->get($import->result_path), true, 512, JSON_THROW_ON_ERROR);
            foreach (['summary', 'averages', 'parsed_data', 'full_average_row'] as $key) {
                $data[$key] = json_encode($canonical[$key] ?? [], JSON_THROW_ON_ERROR);
            }
            $data['filename'] = $import->filename;
            $data['task_id'] = $import->metadata['task_id'] ?? null;
            $data['new_task_id'] = $import->metadata['new_task_id'] ?? null;
        }
        $permanentPath = null;
        if (Storage::disk('test_logs')->exists($tempFilePath)) {
            $newFileName = basename($tempFilePath);
            $permanentPath = 'logs/'.$newFileName;
            Storage::disk('test_logs')->copy($tempFilePath, $permanentPath);
        } else {
            return redirect()->back()->with('error', 'Temporary file not found. Could not save test.');
        }

        try {
            $summary = json_decode($data['summary'], true);
            $averages = json_decode($data['averages'], true);
            $parsedData = json_decode($data['parsed_data'], true);
            $fullAverageRow = isset($data['full_average_row']) ? json_decode($data['full_average_row'], true) : [];

            // Recalculate full metrics including fluid properties
            if (isset($parsedData['test_data']['rows'])) {
                $rows = $parsedData['test_data']['rows'];
                $fullMetrics = array_replace($this->calculationService->calculateStandardizedMetrics($rows), app(LogMeasurementSummary::class)->fromRows($rows, $parsedData['test_data']['columns'] ?? array_keys($rows[0] ?? []))['metrics']);

                // Map calculated metrics to standard field names
                // Water Cut and BS&W remain separate measured quantities.
                $fullMetrics['pressure'] = $fullMetrics['avg_pressure'] ?? null;
                $fullMetrics['temperature'] = $fullMetrics['avg_temperature'] ?? null;

                $averages = $fullMetrics;
            }

            // Create WellTest record
            $wellTest = WellTest::create([
                'client' => $summary['client'],
                'field' => $summary['field'],
                'well' => $summary['well'],
                'operator' => $summary['operator'],
                'test_date' => $summary['test_date'],
                'test_type' => $summary['test_type'],
                'wellhead_tower' => $summary['wellhead_tower'],
                'wellhead_string' => $summary['wellhead_string'],
                'choke_size' => $summary['choke_size'],
                'upstream_choke' => $summary['upstream_choke'],
                'downstream_choke' => $summary['downstream_choke'],
                'start_time' => $summary['start_time'],
                'end_time' => $summary['end_time'],
                'metadata' => $parsedData['metadata'] ?? [],
                'test_data' => $parsedData['test_data'] ?? [],
                'calculated_metrics' => $averages,
                'filename' => $data['filename'],
                'log_file_path' => $permanentPath,
            ]);

            if (isset($import)) {
                $import->update(['well_test_id' => $wellTest->id]);
            }

            // Handle task completion if task_id is present
            if (isset($data['task_id']) && $data['task_id']) {
                $task = PlanTask::findOrFail($data['task_id']);

                // Get oil field ID from the tower
                $tower = $task->towerModel;
                $oilFieldId = $tower ? $tower->oil_field_id : null;

                // Extract detailed metrics from parsed data
                $detailedMetricsExtractor = app(MPFMDetailedMetricsExtractorService::class);
                $detailedMetrics = $detailedMetricsExtractor->extractDetailedMetrics($parsedData, '');

                // Extract timing information
                $testStartedAt = $detailedMetrics['timing']['test_started_at'] ?? $summary['start_time'];
                $testCompletedAt = $detailedMetrics['timing']['test_completed_at'] ?? $summary['end_time'];
                $testDurationHours = $detailedMetrics['timing']['test_duration_hours'] ?? null;
                $testStableDurationHours = $detailedMetrics['timing']['test_stable_duration_hours'] ?? null;

                // Create MPFMTest linked to task
                $mpfmTestData = [
                    'user_id' => auth()->id(),
                    'oil_field_id' => $oilFieldId,
                    'tower_id' => $task->tower_id,
                    'oil_string_id' => $task->oil_string_id,
                    'plan_task_id' => $task->id,
                    'well_test_id' => $wellTest->id,
                    'test_date' => $summary['test_date'] ?? now()->format('Y-m-d'),
                    'oil_rate' => $averages['oil_rate'] ?? null,
                    'gas_rate' => $averages['gas_rate'] ?? null,
                    'water_cut' => $averages['water_cut'] ?? null,
                    'pressure' => $averages['pressure'] ?? null,
                    'temperature' => $averages['temperature'] ?? null,
                    'gor' => $averages['gor'] ?? null,
                    'calculated_kpis' => $averages,
                    'log_file_path' => $permanentPath,
                    'raw_log_data' => $parsedData,
                    'test_duration_minutes' => $this->calculateTestDuration($summary['start_time'], $summary['end_time']),
                    'test_started_at' => $testStartedAt,
                    'test_completed_at' => $testCompletedAt,
                    'test_duration_hours' => $testDurationHours,
                    'test_stable_duration_hours' => $testStableDurationHours,
                    'detailed_metrics' => $detailedMetrics,
                    // Extract individual metrics from detailed metrics
                    'qo_sc' => $detailedMetrics['flow_rates']['standard_conditions']['qo_sc']['value'] ?? null,
                    'qw_sc' => $detailedMetrics['flow_rates']['standard_conditions']['qw_sc']['value'] ?? null,
                    'qg_sc' => $detailedMetrics['flow_rates']['standard_conditions']['qg_sc']['value'] ?? null,
                    'qo_lc' => $detailedMetrics['flow_rates']['line_conditions']['qo_lc']['value'] ?? null,
                    'qw_lc' => $detailedMetrics['flow_rates']['line_conditions']['qw_lc']['value'] ?? null,
                    'qg_lc' => $detailedMetrics['flow_rates']['line_conditions']['qg_lc']['value'] ?? null,
                    'bsw' => $detailedMetrics['water_cut_metrics']['bsw']['value'] ?? null,
                    'wlr' => $detailedMetrics['water_cut_metrics']['wlr']['value'] ?? null,
                    'gvf' => $detailedMetrics['gas_oil_relations']['gvf']['value'] ?? null,
                    'pressure_avg' => $averages['avg_pressure'] ?? null,
                    'temperature_avg' => $averages['avg_temperature'] ?? null,
                    'test_total_data_points' => $detailedMetrics['timing']['test_total_data_points'] ?? count($parsedData['test_data']['rows'] ?? []),
                ];

                $mpfmTest = MPFMTest::create($mpfmTestData);
                app(ReportHistory::class)->capture($mpfmTest, auth()->user(), 'log.imported');

                // Mark task as completed
                $task->update([
                    'mpfm_test_id' => $mpfmTest->id,
                    'completion_status' => 'completed',
                    'completed_at' => now(),
                    'state' => TaskState::COMPLETED,
                ]);

                // Notify stakeholders about test upload
                $operator = auth()->user();

                // Get department supervisor
                if ($task->department) {
                    $departmentManager = User::where('department_id', $task->department->id)
                        ->whereHas('roles', function ($q) {
                            $q->where('name', 'department_manager');
                        })
                        ->first();

                    if ($departmentManager) {
                        $departmentManager->notify(new TestUploadedNotification($task, $operator));
                    }
                }

                // Notify surveillance supervisor
                if ($task->surveillance_supervisor_id) {
                    $surveillanceSupervisor = User::find($task->surveillance_supervisor_id);
                    if ($surveillanceSupervisor) {
                        $surveillanceSupervisor->notify(new TestUploadedNotification($task, $operator));
                    }
                }

                // Notify all admins
                $admins = User::whereHas('roles', function ($q) {
                    $q->where('name', 'admin');
                })->get();

                foreach ($admins as $admin) {
                    $admin->notify(new TestUploadedNotification($task, $operator));
                }

                // Also notify supervisor if daily plan exists (existing logic)
                if ($task->monthlyPlan && $task->monthlyPlan->createdBy) {
                    $task->monthlyPlan->createdBy->notify(new TaskCompletedNotification($task, $mpfmTest));
                }

                return redirect()->route('operator.tasks.show', $task)
                    ->with('success', 'Test uploaded and task completed successfully!');
            }

            // Handle new-style Task completion if new_task_id is present
            if (isset($data['new_task_id']) && $data['new_task_id']) {
                $newTask = NewTask::whereKey($data['new_task_id'])->lockForUpdate()->firstOrFail();
                abort_if($newTask->mpfm_test_id, 409, 'This task already has an imported report. Review or revise that report first.');
                if ($newTask) {
                    // Create MPFMTest linked to new task
                    $sourceHour = Carbon::parse($summary['start_time'])->hour;
                    $mpfmTest = MPFMTest::create([
                        'user_id' => auth()->id(),
                        'oil_field_id' => $newTask->tower?->oil_field_id,
                        'status' => 'submitted',
                        'tower_id' => $newTask->tower_id,
                        'oil_string_id' => $newTask->oil_string_id,
                        'shift' => $sourceHour >= 6 && $sourceHour < 14 ? 'morning' : ($sourceHour >= 14 && $sourceHour < 22 ? 'afternoon' : 'night'),
                        'bsw' => $averages['bsw'] ?? null,
                        'wlr' => $averages['wlr'] ?? null,
                        'gvf' => $averages['gvf'] ?? null,
                        'pressure_avg' => $averages['avg_pressure'] ?? null,
                        'temperature_avg' => $averages['avg_temperature'] ?? null,
                        'well_test_id' => $wellTest->id,
                        'test_date' => $summary['test_date'] ?? now()->format('Y-m-d'),
                        'oil_rate' => $averages['oil_rate'] ?? null,
                        'gas_rate' => $averages['gas_rate'] ?? null,
                        'water_cut' => $averages['water_cut'] ?? null,
                        'pressure' => $averages['pressure'] ?? null,
                        'temperature' => $averages['temperature'] ?? null,
                        'gor' => $averages['gor'] ?? null,
                        'calculated_kpis' => $averages,
                        'log_file_path' => $permanentPath,
                        'raw_log_data' => $parsedData,
                        'test_duration_minutes' => $this->calculateTestDuration($summary['start_time'], $summary['end_time']),
                    ]);

                    $newTask->update(['mpfm_test_id' => $mpfmTest->id]);
                    app(ReportHistory::class)->capture($mpfmTest, auth()->user(), 'log.imported');
                    app(OperationsAccess::class)->audit(auth()->user(), 'task.report_submitted', 'task', $newTask->id, ['mpfm_test_id' => $mpfmTest->id]);

                    // Uploading a log does not constitute an independent department review.
                    return redirect()->route('tasks.show', $newTask)
                        ->with('success', 'Report linked to this task and submitted for independent review.');
                }
            }

        } catch (\Exception $e) {
            if ($permanentPath && Storage::disk('test_logs')->exists($permanentPath)) {
                Storage::disk('test_logs')->delete($permanentPath);
            }
            if (isset($import)) {
                throw $e;
            }
            report($e);

            return redirect()->back()->with('error', 'The test could not be saved. Please retry.');
        }

        // Manual upload (no task): also register it as an MPFM test so it appears in the MPFM Tests list
        $mpfmTest = app(WellTestMpfmSync::class)->create($wellTest, auth()->user());
        if ($mpfmTest) {
            return redirect()->route('mpfm_tests.show', $mpfmTest)
                ->with('success', 'Well test saved to the archive and added to MPFM tests (draft).');
        }

        return redirect()->route('well_tests.index')
            ->with('success', 'Well test saved to the archive. It could not be linked to an MPFM test because the oil string "'.($summary['wellhead_string'] ?? '').'" was not found.');
    }

    /**
     * View test result for supervisor review
     */
    public function viewTest($mpfmTestId)
    {
        $mpfmTest = MPFMTest::findOrFail($mpfmTestId);
        $this->authorize('view', $mpfmTest);
        return redirect()->route('mpfm_tests.show', $mpfmTest);
    }

    /**
     * Approve or reject test result
     */
    public function approveTest(Request $request, $mpfmTestId)
    {
        $test = MPFMTest::findOrFail($mpfmTestId);
        $data = $request->validate(['action' => 'required|in:approve,reject', 'remarks' => 'required_if:action,reject|nullable|string|max:1000']);
        $decision = $data['action'] === 'reject' ? 'rejected' : match ($test->status) {
            'submitted' => 'approved_by_department','approved_by_department' => 'approved_by_surveillance','approved_by_surveillance' => 'approved',default => 'invalid'
        };
        app(MPFMReview::class)->decide($request->user(), $test, $decision, $data['remarks'] ?? null);

        return back()->with('success', 'Review stage recorded.');
    }

    public function index()
    {
        $wellTests = WellTest::orderBy('created_at', 'desc')->paginate(10);

        return view('logs.index', compact('wellTests'));
    }

    public function show($id)
    {
        $wellTest = WellTest::findOrFail($id);

        $rows = $wellTest->test_data['rows'] ?? [];
        $columns = $rows ? array_keys($rows[0]) : [];
        $timeColumn = 'Date & Time';

        $ratesChartData = $this->chartService->prepareRatesChartData($columns, $rows, $timeColumn);
        $gorChartData = $this->chartService->prepareGorChartData($columns, $rows, $timeColumn);
        $fullAverageRow = $this->chartService->prepareFullAverageRow(['test_data' => ['columns' => $columns, 'rows' => $rows]]);

        return view('logs.saved_results', [
            'wellTest' => $wellTest,
            'rates_chart_data' => $ratesChartData,
            'gor_chart_data' => $gorChartData,
            'full_average_row' => $fullAverageRow,
        ]);
    }

    // === Helper Functions ===

    /**
     * Helper function to parse datetime safely
     */
    private function parseDateTimeSafe($dateTimeStr, $defaultDate)
    {
        if (! $dateTimeStr || trim($dateTimeStr) === '') {
            return $defaultDate;
        }

        try {
            // Try different datetime formats
            $formats = [
                'Y-m-d H:i:s',
                'd-M-Y H:i:s',
                'd/m/Y H:i:s',
                'm/d/Y H:i:s',
                'Y-m-d H:i',
                'd/m/Y H:i',
                'm/d/Y H:i',
            ];

            foreach ($formats as $format) {
                $date = DateTime::createFromFormat($format, trim($dateTimeStr));
                if ($date) {
                    return Carbon::instance($date);
                }
            }

            // Fallback to default parser
            return Carbon::parse(trim($dateTimeStr));
        } catch (\Exception $e) {
            return $defaultDate;
        }
    }

    /**
     * Calculate test duration in minutes
     */
    private function calculateTestDuration($startTime, $endTime): ?int
    {
        try {
            $start = $startTime instanceof Carbon ? $startTime : Carbon::parse($startTime);
            $end = $endTime instanceof Carbon ? $endTime : Carbon::parse($endTime);

            return $start->diffInMinutes($end);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Show test approval page with validation results
     */
    public function showTestApproval($mpfmTestId)
    {
        $mpfmTest = MPFMTest::with([
            'planTask.oilString.tower',
            'latestValidation',
            'latestComparison',
        ])->findOrFail($mpfmTestId);

        // Run validation if not done yet
        if (! $mpfmTest->latestValidation || $mpfmTest->needsRevalidation()) {
            $validationService = app(MPFMValidationService::class);
            $validationService->validateTest($mpfmTest, true);
            $mpfmTest->load('latestValidation');
        }

        return view('supervisor.test_approval', compact('mpfmTest'));
    }
}
