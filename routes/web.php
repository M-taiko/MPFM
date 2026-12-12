<?php

use App\Http\Controllers\Api\OilFieldApiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CoordinationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DepartmentTaskController;
use App\Http\Controllers\DepartmentUserController;
use App\Http\Controllers\LogImportController;
use App\Http\Controllers\MonthlyPlanController;
use App\Http\Controllers\MPFMPlanController;
use App\Http\Controllers\MPFMSupervisorController;
use App\Http\Controllers\MyWorkController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OilFieldController;
use App\Http\Controllers\OilStringController;
use App\Http\Controllers\OperationsCentreController;
use App\Http\Controllers\OperationsHealthController;
use App\Http\Controllers\OperatorDashboardController;
use App\Http\Controllers\QuickOptionsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SupervisorDashboardController;
use App\Http\Controllers\SurveillanceSupervisorController;
use App\Http\Controllers\TaskArchiveController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskCreationController;
use App\Http\Controllers\TaskImportController;
use App\Http\Controllers\TaskStateController;
use App\Http\Controllers\TeamsController;
use App\Http\Controllers\TowerController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValidationRuleController;
use App\Http\Controllers\VxLogController;
use App\Http\Controllers\WellRecordController;
use App\Http\Controllers\WellTestController;
use App\Http\Controllers\WorkspaceFeedController;
use App\Models\Location;
use App\Models\OilField;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register']);

/*
|--------------------------------------------------------------------------
| Dashboard
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->prefix('quick-options')->name('quick_options.')->group(function () {
    Route::get('/{kind}/create', [QuickOptionsController::class, 'create'])->name('create');
    Route::get('/{kind}/options', [QuickOptionsController::class, 'options'])->name('options');
    Route::post('/{kind}', [QuickOptionsController::class, 'store'])->name('store');
});
Route::get('/workspace/updates', WorkspaceFeedController::class)->middleware('auth')->name('workspace.updates');
Route::get('/my-work', [MyWorkController::class, 'index'])->middleware('auth')->name('my_work.index');
Route::get('/my-work/plan-tasks/{task}', [MyWorkController::class, 'legacy'])->middleware('auth')->name('my_work.legacy');
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

/*
|--------------------------------------------------------------------------
| Notifications
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/{id}/mark-as-read', [NotificationController::class, 'markAsRead'])->name('mark-as-read');
    Route::post('/mark-all-as-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-as-read');
    Route::delete('/{id}', [NotificationController::class, 'delete'])->name('delete');
    Route::delete('/', [NotificationController::class, 'deleteAll'])->name('delete-all');
});

/*
|--------------------------------------------------------------------------
| Roles
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('coordination', [CoordinationController::class, 'index'])->name('coordination.index');
    Route::get('coordination/availability', [CoordinationController::class, 'availability'])->name('coordination.availability');
    Route::get('coordination/bulk', [CoordinationController::class, 'assignment'])->name('coordination.bulk');
    Route::get('coordination/assign/{source}/{id}', [CoordinationController::class, 'assignment'])->whereIn('source', ['task', 'legacy', 'well_test'])->whereNumber('id')->name('coordination.assignment');
    Route::post('coordination/assign', [CoordinationController::class, 'assign'])->name('coordination.assign');
    Route::get('teams/{team}', [TeamsController::class, 'show'])->name('teams.show');
    Route::put('teams/{team}', [TeamsController::class, 'update'])->name('teams.update');
    Route::post('teams/{team}/archive', [TeamsController::class, 'archive'])->name('teams.archive');
    Route::get('teams', [TeamsController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamsController::class, 'store'])->name('teams.store');
    Route::post('teams/appointments', [TeamsController::class, 'appointment'])->name('teams.appointment');
    Route::post('teams/{team}/members', [TeamsController::class, 'member'])->name('teams.member');
    Route::put('teams/{team}/members/{member}', [TeamsController::class, 'permissions'])->name('teams.permissions');
    Route::delete('teams/{team}/members/{member}', [TeamsController::class, 'release'])->name('teams.release');

    Route::get('/roles', [RolePermissionController::class, 'indexRoles'])->name('roles.index');
    Route::get('/roles/create', [RolePermissionController::class, 'createRole'])->name('roles.create');
    Route::post('/roles', [RolePermissionController::class, 'storeRole'])->name('roles.store');
    Route::get('/roles/{role}/edit', [RolePermissionController::class, 'editRole'])->name('roles.edit');
    Route::put('/roles/{role}', [RolePermissionController::class, 'updateRole'])->name('roles.update');
    Route::delete('/roles/{role}', [RolePermissionController::class, 'destroyRole'])->name('roles.destroy');

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    */
    Route::get('/permissions', [RolePermissionController::class, 'indexPermissions'])->name('permissions.index');
    Route::get('/permissions/create', [RolePermissionController::class, 'createPermission'])->name('permissions.create');
    Route::post('/permissions', [RolePermissionController::class, 'storePermission'])->name('permissions.store');
    Route::get('/permissions/{permission}/edit', [RolePermissionController::class, 'editPermission'])->name('permissions.edit');
    Route::put('/permissions/{permission}', [RolePermissionController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/permissions/{permission}', [RolePermissionController::class, 'destroyPermission'])->name('permissions.destroy');

    /*
    |--------------------------------------------------------------------------
    | Users CRUD Operations
    |--------------------------------------------------------------------------
    */
    Route::resource('users', UserController::class)->names([
        'index' => 'users.index',
        'create' => 'users.create',
        'store' => 'users.store',
        'show' => 'users.show',
        'edit' => 'users.edit',
        'update' => 'users.update',
        'destroy' => 'users.destroy',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Users Role/Permission Management
    |--------------------------------------------------------------------------
    */
    Route::post('/users/{user}/assign-role', [RolePermissionController::class, 'assignRole'])->name('users.assign-role');
    Route::post('/users/{user}/assign-permission', [RolePermissionController::class, 'assignPermission'])->name('users.assign-permission');
    Route::delete('/users/{user}/remove-role/{roleName}', [RolePermissionController::class, 'removeRole'])->name('users.remove-role');
    Route::delete('/users/{user}/remove-permission/{permissionName}', [RolePermissionController::class, 'removePermission'])->name('users.remove-permission');

    /*
    |--------------------------------------------------------------------------
    | API Endpoints for Role/Permission Management
    |--------------------------------------------------------------------------
    */
    Route::get('/api/role-permissions/{role}', [RolePermissionController::class, 'getRolePermissions']);
    Route::put('/roles/{role}/permissions', [RolePermissionController::class, 'updateRolePermissions'])->name('roles.permissions.update');

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    */
    Route::get('/reports/job-officer', [DashboardController::class, 'jobOfficerReport'])->name('reports.job_officer');
    Route::get('/reports/reservoir-engineer', [DashboardController::class, 'reservoirEngineerReport'])->name('reports.reservoir_engineer');
    Route::get('/reports/production-supervisor', [DashboardController::class, 'productionSupervisorReport'])->name('reports.production_supervisor');
    Route::get('/reports/mpfm-supervisor', [DashboardController::class, 'mpfmSupervisorReport'])->name('reports.mpfm_supervisor');
    Route::get('/reports/mpfm-operator', [DashboardController::class, 'mpfmOperatorReport'])->name('reports.mpfm_operator');
});

/*
|--------------------------------------------------------------------------
| Vx Log
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/upload', [VxLogController::class, 'showUploadForm'])->name('upload.form');
    Route::post('/process-log', [LogImportController::class, 'store'])->name('process.log');
    Route::get('/imports/{import}', [LogImportController::class, 'show'])->name('imports.show');
    Route::get('/imports/{import}/status', [LogImportController::class, 'status'])->name('imports.status');
    Route::get('/imports/{import}/preview', [LogImportController::class, 'preview'])->name('imports.preview');
    Route::post('/imports/{import}/retry', [LogImportController::class, 'retry'])->middleware('throttle:10,1')->name('imports.retry');
    Route::get('/chart-data', [VxLogController::class, 'getChartDataForUnit'])->name('chart.data');
    Route::post('/tests/store', [LogImportController::class, 'commit'])->name('tests.store');
    Route::get('/mpfm-tests/{mpfmTest}/view', [VxLogController::class, 'viewTest'])->name('mpfm-tests.view');
    Route::post('/mpfm-tests/{mpfmTest}/approve', [VxLogController::class, 'approveTest'])->name('mpfm-tests.approve');
});

/*
|--------------------------------------------------------------------------
| Well Tests  ✅ (الجزء المهم)
|--------------------------------------------------------------------------
*/

// Well Tests
Route::get('well-tests/datatables', [WellTestController::class, 'getDatatables'])
    ->name('well_tests.datatables');

Route::get('/well-tests/compare', [WellTestController::class, 'compareForm'])
    ->name('well_tests.compare');
Route::resource('well-tests', WellTestController::class)
    ->names('well_tests');
Route::get('well-tests/{id}/print', [WellTestController::class, 'print'])
    ->whereNumber('id')
    ->name('well_tests.print');
/** Compare */
Route::post('/well-tests/compare', [WellTestController::class, 'compare'])
    ->name('well_tests.compare.submit');

/*
|--------------------------------------------------------------------------
| MPFM Plans
|--------------------------------------------------------------------------
*/
Route::resource('mpfm-plans', MPFMPlanController::class)->names('mpfm_plans');
Route::post('/mpfm-plans/{planId}/steps', [MPFMPlanController::class, 'addStep'])->name('mpfm_plans.steps.add');
Route::post('/mpfm-steps/{stepId}/readings', [MPFMPlanController::class, 'addReading'])->name('mpfm_steps.readings.add');
Route::get('/mpfm-plans/{id}/report', [MPFMPlanController::class, 'generateReport'])->name('mpfm_plans.report');

/*
|--------------------------------------------------------------------------
| Core Asset Management
|--------------------------------------------------------------------------
*/
Route::resource('oil-fields', OilFieldController::class)->middleware('auth')->names('oil_fields');
Route::post('oil-fields/{oil_field}/testing-units', [OilFieldController::class, 'assignVessel'])->middleware('auth')->name('oil_fields.vessels.assign');
Route::delete('oil-fields/{oil_field}/testing-units/{test_vessel}', [OilFieldController::class, 'releaseVessel'])->middleware('auth')->name('oil_fields.vessels.release');
Route::resource('towers', TowerController::class)->middleware('auth')->names('towers');
Route::resource('oil-strings', OilStringController::class)->middleware('auth')->names('oil_strings');

/*
|--------------------------------------------------------------------------
| MPFM Operations
|--------------------------------------------------------------------------
*/
require __DIR__.'/modules/mpfm.php';

/*
|--------------------------------------------------------------------------
| Test Vessel Operations
|--------------------------------------------------------------------------
*/
require __DIR__.'/modules/well-testing.php';

/*
|--------------------------------------------------------------------------
| Wire Line (memory gauge surveys & interventions)
|--------------------------------------------------------------------------
*/
require __DIR__.'/modules/wireline.php';

/*
|--------------------------------------------------------------------------
| Stimulation (acidizing / fracturing packages, equipment, chemicals, operations)
|--------------------------------------------------------------------------
*/
require __DIR__.'/modules/stimulation.php';

/*
|--------------------------------------------------------------------------
| Locations (onshore / offshore sites: wellhead towers, desert wellsites, platforms...)
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('locations', fn () => redirect()->route('oil_fields.index'))->name('locations.index');
    Route::get('locations/create', fn () => redirect()->route('oil_fields.create'));
    Route::get('locations/{location}/fields/{field}/towers/{tower}', function (Location $location, OilField $field, Tower $tower) {
        abort_unless($field->location_id == $location->id && $tower->oil_field_id == $field->id, 404);

        return redirect()->route('towers.show', $tower);
    });
    Route::get('locations/{location}/fields/{field}', function (Location $location, OilField $field) {
        abort_unless($field->location_id == $location->id, 404);

        return redirect()->route('oil_fields.show', $field);
    });
    Route::get('locations/{location}/{edit?}', function (Location $location) {
        $fields = $location->fields()->get();

        return $fields->count() === 1 ? redirect()->route('oil_fields.show', $fields->first()) : redirect()->route('oil_fields.index');
    })->where('edit', 'edit');
});

/*
|--------------------------------------------------------------------------
| Well Integrity (barriers, annulus pressures, inspections, anomalies)
|--------------------------------------------------------------------------
*/
require __DIR__.'/modules/integrity.php';

/*
|--------------------------------------------------------------------------
| Reports
|--------------------------------------------------------------------------
*/
Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('/reports/operator-performance', [ReportController::class, 'operatorPerformance'])->name('reports.operator_performance');
Route::get('/reports/mpfm-tests-count', [ReportController::class, 'mpfmTestsCount'])->name('reports.mpfm_tests_count');
Route::get('/reports/tower-efficiency', [ReportController::class, 'towerEfficiency'])->name('reports.tower_efficiency');
Route::get('/reports/field-production-summary', [ReportController::class, 'fieldProductionSummary'])->name('reports.field_production_summary');
Route::get('/reports/date-shift', [ReportController::class, 'dateShift'])->name('reports.date_shift');

/*
|--------------------------------------------------------------------------
| Daily Plans - DEPRECATED (Use Unified Task System instead - Phase 2)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    // Supervisor Routes
    Route::prefix('supervisor')->name('supervisor.')->group(function () {
        Route::get('/dashboard', [SupervisorDashboardController::class, 'index'])->name('dashboard');
        Route::get('/calendar', [SupervisorDashboardController::class, 'calendar'])->name('calendar');
    });

    // Operator Routes
    Route::prefix('operator')->name('operator.')->group(function () {
        Route::get('/dashboard', [OperatorDashboardController::class, 'index'])->name('dashboard');
        Route::get('/tasks', [OperatorDashboardController::class, 'tasks'])->name('tasks');
        Route::get('/calendar', [OperatorDashboardController::class, 'calendar'])->name('calendar');
        Route::get('/history', [OperatorDashboardController::class, 'history'])->name('history');
    });

    // API Routes for AJAX calls
    Route::get('/api/oil-fields/{oilField}/towers', [OilFieldApiController::class, 'getTowers']);
    Route::get('/api/oil-fields/{oilField}/oil-strings', [OilFieldApiController::class, 'getOilStrings']);
});

/*
|--------------------------------------------------------------------------
| Monthly Plans System (Job Officer → MPFM Supervisor → Operator)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    // Job Officer Routes - Monthly Plan Management
    Route::prefix('monthly-plans')->name('monthly-plans.')->group(function () {
        Route::get('/', [MonthlyPlanController::class, 'index'])->name('index');
        Route::get('/create', [MonthlyPlanController::class, 'create'])->name('create');
        Route::post('/', [MonthlyPlanController::class, 'store'])->name('store');
        Route::get('/{monthlyPlan}', [MonthlyPlanController::class, 'show'])->name('show');
        Route::get('/{monthlyPlan}/edit', [MonthlyPlanController::class, 'edit'])->name('edit');
        Route::put('/{monthlyPlan}', [MonthlyPlanController::class, 'update'])->name('update');
        Route::delete('/{monthlyPlan}', [MonthlyPlanController::class, 'destroy'])->name('destroy');

        // Add tasks to plan
        // More specific routes first
        Route::get('/{monthlyPlan}/tasks/create', [MonthlyPlanController::class, 'createTask'])->name('tasks.create');
        Route::get('/{monthlyPlan}/tasks/{task}', [MonthlyPlanController::class, 'taskDetails'])->name('tasks.show');
        Route::get('/{monthlyPlan}/tasks/{task}/details', [MonthlyPlanController::class, 'getTaskDetails'])->name('tasks.details');
        Route::post('/{monthlyPlan}/tasks', [MonthlyPlanController::class, 'storeTask'])->name('tasks.store');
        Route::delete('/{monthlyPlan}/tasks/{task}', [MonthlyPlanController::class, 'deleteTask'])->name('tasks.destroy');

        // Submit for review
        Route::post('/{monthlyPlan}/submit', [MonthlyPlanController::class, 'submitForReview'])->name('submit');

        // AJAX endpoints for cascading dropdowns
        Route::get('/api/wells-by-tower/{tower}', [MonthlyPlanController::class, 'getWellsByTower'])->name('api.wells-by-tower');
        Route::get('/api/strings-by-well', [MonthlyPlanController::class, 'getStringsByWell'])->name('api.strings-by-well');
        Route::get('/api/department-fields/{departmentId}', [MonthlyPlanController::class, 'getDepartmentFields'])->name('api.department-fields');
    });

    // Task Archive Routes - View completed tasks
    Route::prefix('task-archive')->name('task-archive.')->group(function () {
        Route::get('/', [TaskArchiveController::class, 'index'])->name('index');
        Route::get('/{task}', [TaskArchiveController::class, 'show'])->name('show');
    });

    // Surveillance Supervisor Routes - Review and Approve
    Route::prefix('surveillance')->name('surveillance.')->group(function () {
        Route::get('/dashboard', [SurveillanceSupervisorController::class, 'dashboard'])->name('dashboard');
        Route::get('/tasks/{task}/view', [SurveillanceSupervisorController::class, 'viewTask'])->name('view-task');
        Route::get('/', [SurveillanceSupervisorController::class, 'index'])->name('index');
        Route::get('/plans/{monthlyPlan}/review', [SurveillanceSupervisorController::class, 'reviewPlan'])->name('review');
        Route::get('/plans/{monthlyPlan}/tasks/{planTask}/details', [SurveillanceSupervisorController::class, 'getTaskDetails'])->name('task-details');
        Route::post('/plans/{monthlyPlan}/tasks/{planTask}/approve', [SurveillanceSupervisorController::class, 'approveTask'])->name('approve-task');
        Route::post('/plans/{monthlyPlan}/tasks/{planTask}/reject', [SurveillanceSupervisorController::class, 'rejectTask'])->name('reject-task');
        Route::post('/plans/{monthlyPlan}/approve', [SurveillanceSupervisorController::class, 'approvePlan'])->name('approve');
        Route::post('/plans/{monthlyPlan}/reject', [SurveillanceSupervisorController::class, 'rejectPlan'])->name('reject');

        // AJAX endpoints for task assignment modal (legacy PlanTask)
        Route::get('/tasks/{task}/assign-modal', [SurveillanceSupervisorController::class, 'getTaskAssignmentModal'])->name('task-assign-modal');
        Route::post('/tasks/{task}/assign-to-department/{department}', [SurveillanceSupervisorController::class, 'assignTaskToDepartment'])->name('assign-task-to-department');

        // New Task model — approve/reject from surveillance
        Route::post('/new-tasks/{task}/approve', [SurveillanceSupervisorController::class, 'approveNewTask'])->name('new-task.approve');
        Route::post('/new-tasks/{task}/reject', [SurveillanceSupervisorController::class, 'rejectNewTask'])->name('new-task.reject');
    });

    // MPFM Supervisor Routes - Review and Assign
    Route::prefix('mpfm-supervisor')->name('mpfm-supervisor.')->group(function () {
        Route::get('/dashboard', [MPFMSupervisorController::class, 'dashboard'])->name('dashboard');

        // Plan Review
        Route::get('/plans/{monthlyPlan}/review', [MPFMSupervisorController::class, 'reviewPlan'])->name('review');
        Route::post('/plans/{monthlyPlan}/approve', [MPFMSupervisorController::class, 'approvePlan'])->name('approve');
        Route::post('/plans/{monthlyPlan}/reject', [MPFMSupervisorController::class, 'rejectPlan'])->name('reject');

        // Task Assignment
        Route::get('/plans/{monthlyPlan}/assign', [MPFMSupervisorController::class, 'assignmentView'])->name('assign');
        Route::post('/tasks/{planTask}/assign-operator', [MPFMSupervisorController::class, 'assignOperator'])->name('assign-operator');
        Route::post('/tasks/bulk-assign', [MPFMSupervisorController::class, 'bulkAssignOperator'])->name('bulk-assign');
        Route::post('/tasks/{task}/assign', [MPFMSupervisorController::class, 'assignTask'])->name('assign-task');
        Route::post('/tasks/{task}/add-operator', [MPFMSupervisorController::class, 'addOperatorToTask'])->name('add-operator');
        Route::post('/tasks/{task}/remove-operator', [MPFMSupervisorController::class, 'removeOperatorFromTask'])->name('remove-operator');

        // Task Management
        Route::put('/tasks/{planTask}', [MPFMSupervisorController::class, 'updateTask'])->name('update-task');

        // Progress Monitoring
        Route::get('/plans/{monthlyPlan}/monitor', [MPFMSupervisorController::class, 'monitorProgress'])->name('monitor');

        // Monthly tasks view with filters
        Route::get('/monthly-tasks', [OperatorDashboardController::class, 'monthlyTasks'])->name('monthly-tasks');
    });

    // Operator Routes - View and Execute Tasks
    Route::prefix('operator')->name('operator.')->group(function () {
        // Dashboard already exists, update it
        Route::get('/dashboard', [OperatorDashboardController::class, 'index'])->name('dashboard');
        Route::get('/tasks', [OperatorDashboardController::class, 'tasks'])->name('tasks');
        Route::get('/tasks/{planTask}', [OperatorDashboardController::class, 'showTask'])->name('tasks.show');
        Route::post('/tasks/{planTask}/start', [OperatorDashboardController::class, 'startTask'])->name('tasks.start');

        // Upload log with auto-fill
        Route::get('/tasks/{planTask}/upload', [OperatorDashboardController::class, 'uploadLog'])->name('tasks.upload');
        Route::post('/tasks/{planTask}/upload', [OperatorDashboardController::class, 'storeUploadLog'])->name('tasks.upload.store');

        // Monthly tasks view with filters
        Route::get('/monthly-tasks', [OperatorDashboardController::class, 'monthlyTasks'])->name('monthly-tasks');

        // Calendar and History
        Route::get('/calendar', [OperatorDashboardController::class, 'calendar'])->name('calendar');
        Route::get('/history', [OperatorDashboardController::class, 'history'])->name('history');
    });

    // ============================================================
    // Task State Management Routes (State Machine)
    // ============================================================
    Route::prefix('tasks/{task}/state')->name('tasks.state.')->group(function () {
        // Job Officer Actions
        Route::post('submit-to-surveillance', [TaskStateController::class, 'submitToSurveillance'])
            ->name('submit-to-surveillance');

        // Surveillance Supervisor Actions
        Route::post('assign-to-mpfm', [TaskStateController::class, 'assignToMPFM'])
            ->name('assign-to-mpfm');
        Route::post('send-back-to-draft', [TaskStateController::class, 'sendBackToDraft'])
            ->name('send-back-to-draft');

        // Operator Actions
        Route::post('start', [TaskStateController::class, 'startTask'])
            ->name('start');

        // MPFM Supervisor Actions
        Route::post('review-mpfm', [TaskStateController::class, 'reviewAsMPFM'])
            ->name('review-mpfm');

        // Surveillance Supervisor Review
        Route::post('review-surveillance', [TaskStateController::class, 'reviewAsSurveillance'])
            ->name('review-surveillance');

        // Job Officer Final Approval
        Route::post('final-approve', [TaskStateController::class, 'finalApprove'])
            ->name('final-approve');

        // View State History
        Route::get('history', [TaskStateController::class, 'showHistory'])
            ->name('history');
    });

    // Bulk Operations
    Route::post('tasks/bulk-transition', [TaskStateController::class, 'bulkTransition'])
        ->name('tasks.bulk-transition');

    // Workflow Dashboard
    Route::get('workflow/dashboard', [TaskStateController::class, 'dashboard'])
        ->name('workflow.dashboard');

    // MPFM Validation Rules Management (admin/supervisor only)
    Route::middleware('permission:manage-validation-rules')->group(function () {
        Route::resource('validation-rules', ValidationRuleController::class)->parameters(['validation-rules' => 'validationRule']);
    });

    // Test Approval with Validation
    Route::middleware('permission:review-test')->group(function () {
        Route::get('/supervisor/test-approval/{mpfmTest}', [VxLogController::class, 'showTestApproval'])
            ->name('supervisor.test_approval');
        Route::post('/supervisor/approve-test/{mpfmTest}', [VxLogController::class, 'approveTest'])
            ->name('vx_log.approve_test');
    });

    /*
    |--------------------------------------------------------------------------
    | Department Management
    |--------------------------------------------------------------------------
    */
    Route::prefix('departments')->name('departments.')->group(function () {
        Route::get('/{department}/dashboard', [DepartmentController::class, 'dashboard'])->name('dashboard');
        Route::get('/{department}/tasks', [DepartmentController::class, 'tasks'])->name('tasks');
        Route::get('/{department}/operators', [DepartmentController::class, 'operators'])->name('operators');
        Route::get('/{department}/reports', [DepartmentController::class, 'reports'])->name('reports');
        Route::post('/{department}/assign-operator', [DepartmentController::class, 'assignOperator'])->name('assign-operator');
        Route::post('/{department}/tasks/{task}/assign-operator', [DepartmentController::class, 'assignTaskToOperator'])->name('assign-task-operator');

        // Department User Management (Supervisor/Admin only)
        Route::resource('{department}/users', DepartmentUserController::class)->parameters([
            'department' => 'department',
            'users' => 'user',
        ])->names([
            'index' => 'users.index',
            'create' => 'users.create',
            'store' => 'users.store',
            'show' => 'users.show',
            'edit' => 'users.edit',
            'update' => 'users.update',
            'destroy' => 'users.destroy',
        ]);
    });

    /*
    |--------------------------------------------------------------------------
    | Unified Task Management System (Phase 1 Enterprise Refactoring)
    |--------------------------------------------------------------------------
    */
    Route::prefix('tasks')->name('tasks.')->group(function () {
        // Main CRUD operations
        Route::get('/', [TaskController::class, 'index'])->name('index');
        Route::get('/create', [TaskController::class, 'create'])->name('create');

        // Bulk import from Excel
        Route::get('/import', [TaskImportController::class, 'index'])->name('import');
        Route::post('/import', [TaskImportController::class, 'store'])->name('import.store');
        Route::get('/import/template', [TaskImportController::class, 'downloadTemplate'])->name('import.template');

        // Dynamic task creation with cascading dropdowns (MUST be before /{task} route)
        Route::get('/create-advanced', [TaskCreationController::class, 'create'])->name('create-advanced');
        Route::post('/store-advanced', [TaskCreationController::class, 'store'])->name('store-advanced');

        Route::post('/', [TaskController::class, 'store'])->name('store');

        // Supervisor task view (must be before /{task} route to avoid conflicts)
        Route::get('/{task}/supervisor-view', [TaskController::class, 'supervisorView'])->name('supervisor-view');

        Route::get('/{task}', [TaskController::class, 'show'])->name('show');
        Route::get('/{task}/edit', [TaskController::class, 'edit'])->name('edit');
        Route::put('/{task}', [TaskController::class, 'update'])->name('update');
        Route::delete('/{task}', [TaskController::class, 'destroy'])->name('destroy');

        // State transition
        Route::post('/{task}/transition', [TaskController::class, 'transition'])->name('transition');

        // Assign operator and transition to assigned_to_department
        Route::post('/{task}/assign', [TaskController::class, 'assign'])->name('assign');

        // AJAX endpoints for dynamic form population
        Route::post('/api/get-oil-strings', [TaskCreationController::class, 'getOilStrings'])->name('get-oil-strings');
        Route::post('/api/get-department-requirements', [TaskCreationController::class, 'getDepartmentRequirements'])->name('get-department-requirements');
        Route::get('/api/department-fields/{code}', [DepartmentTaskController::class, 'getFields'])->name('api.department-fields');
        Route::post('/api/get-test-type-details', [TaskCreationController::class, 'getTestTypeDetails'])->name('get-test-type-details');
    });

    /*
    |--------------------------------------------------------------------------
    | Department Task Management
    |--------------------------------------------------------------------------
    */
    Route::prefix('department-tasks')->name('department-tasks.')->group(function () {
        Route::get('/{department_id}', [DepartmentTaskController::class, 'index'])->name('index');

        // AJAX endpoints for task assignment
        Route::post('/api/get-assignment-modal', [DepartmentTaskController::class, 'getAssignmentModal'])->name('get-assignment-modal');
        Route::post('/api/assign-operator', [DepartmentTaskController::class, 'assignOperator'])->name('assign-operator');
        Route::post('/api/remove-operator', [DepartmentTaskController::class, 'removeOperator'])->name('remove-operator');
    });

    /*
    |--------------------------------------------------------------------------
    | Department-Specific Dashboards & Task Completion
    |--------------------------------------------------------------------------
    */
    Route::prefix('dept')->name('dept.')->group(function () {
        // Dashboard for each department by code (MPFM, WIRELINE, etc.)
        Route::get('/{code}/dashboard', [DepartmentTaskController::class, 'dashboard'])->name('dashboard');
        Route::get('/{code}/tasks', [DepartmentTaskController::class, 'deptTasks'])->name('tasks');

        // Task completion flow
        Route::get('/complete/{planTask}', [DepartmentTaskController::class, 'showCompletion'])->name('complete');
        Route::post('/complete/{planTask}', [DepartmentTaskController::class, 'storeCompletion'])->name('complete.store');
        Route::get('/result/{planTask}', [DepartmentTaskController::class, 'completionResult'])->name('result');
    });
});

/*
|--------------------------------------------------------------------------
| Test Route
|--------------------------------------------------------------------------
*/
Route::get('/test-role', function () {
    $user = User::first();

    return response()->json([
        'user' => $user?->name,
        'roles' => $user?->roles->pluck('name'),
        'permissions' => $user?->permissions->pluck('name'),
        'has_admin_role' => $user?->hasRole('admin'),
        'can_view_users' => $user?->can('view-users'),
    ]);
})->name('test.role');

Route::middleware('auth')->group(function () {
    Route::get('/operations-centre/health', OperationsHealthController::class)->name('operations.health');
    Route::get('/operations-centre', [OperationsCentreController::class, 'index'])->name('operations.centre');
    Route::post('/operations-centre/reservations', [OperationsCentreController::class, 'reserve'])->name('operations.reserve');
    Route::delete('/operations-centre/reservations/{reservation}', [OperationsCentreController::class, 'cancel'])->name('operations.cancel');
    Route::post('/operations-centre/certificates', [OperationsCentreController::class, 'certificate'])->name('operations.certificate');
    Route::get('/equipment-certificates/{certificate}/document', [OperationsCentreController::class, 'document'])->name('operations.document');
});

Route::middleware('auth')->group(function () {
    Route::get('oil-strings/{oilString}/timeline', [WellRecordController::class, 'timeline'])->name('wells.timeline');
    Route::get('report-history/{kind}/{id}', [WellRecordController::class, 'history'])->name('reports.history');
    Route::post('report-history/{kind}/{id}/revise', [WellRecordController::class, 'revise'])->name('reports.revise');
    Route::post('mpfm-tests/{mpfmTest}/review-stage', [WellRecordController::class, 'review'])->name('reports.review');
});

if (config('packages.enabled', false)) {
    require __DIR__.'/packages.php';
}
