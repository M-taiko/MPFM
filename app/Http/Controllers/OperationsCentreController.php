<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\EquipmentCertificate;
use App\Models\LogImport;
use App\Models\OperationReservation;
use App\Models\TestVessel;
use App\Models\TVTestRequest;
use App\Models\User;
use App\Services\OperationsAccess;
use App\Services\OperationsBooking;
use App\Services\PrivateTestLogs;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OperationsCentreController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $r)
    {
        $actor = $r->user();
        $departmentIds = $actor->isStrictAdmin() ? Department::active()->pluck('id') : $actor->appointments()->where('job', 'supervisor')->pluck('department_id');
        $departments = Department::active()->whereIn('id', $departmentIds)->get();
        $reservations = OperationReservation::with(['equipment', 'operator'])->where('ends_at', '>=', now()->subDay())->where(fn ($q) => $q->whereIn('department_id', $departmentIds)->orWhere('operator_id', $actor->id)->orWhere('user_id', $actor->id))->orderBy('starts_at')->paginate(20);
        $imports = LogImport::where('user_id', $actor->id)->latest()->limit(10)->get();
        $equipment = TestVessel::active()->orderBy('name')->get(['id', 'name']);
        $operators = User::where(fn ($q) => $q->whereHas('teamMemberships', fn ($q) => $q->whereNull('released_at')->whereJsonContains('capabilities', 'record')->whereHas('team', fn ($q) => $q->whereIn('department_id', $departmentIds)))->orWhereHas('appointments', fn ($q) => $q->whereIn('department_id', $departmentIds)->where('job', 'supervisor')))->orderBy('name')->get(['id', 'name']);
        $certificates = $departments->isNotEmpty() ? EquipmentCertificate::with('equipment')->whereDate('expires_on', '<=', now()->addDays(30))->orderBy('expires_on')->limit(20)->get() : collect();
        $alerts = [];
        foreach ($certificates as $c) {
            $alerts[] = ['label' => 'Calibration '.$c->reference.' · '.$c->equipment?->name.' · expires '.$c->expires_on->toDateString(), 'url' => route('test_vessels.show', $c->test_vessel_id)];
        }
        $requests = TVTestRequest::visibleToUser($actor)->whereIn('status', ['open', 'in_progress'])->whereDate('test_date', '<', today())->limit(10)->get();
        foreach ($requests as $req) {
            $alerts[] = ['label' => 'Overdue well test request #'.$req->id, 'url' => route('tv_test_requests.show', $req)];
        }

        $certificateHistory = $departments->isNotEmpty() ? EquipmentCertificate::with('equipment')->latest()->paginate(15, ['*'], 'certificates_page') : collect();

        return view('operations-centre.index', compact('certificateHistory', 'departments', 'reservations', 'imports', 'equipment', 'operators', 'certificates', 'alerts'));
    }

    public function reserve(Request $r, OperationsBooking $booking)
    {
        $data = $r->validate(['kind' => 'nullable|in:work,maintenance', 'title' => 'required|string|max:180', 'department_id' => 'required|exists:departments,id', 'operator_id' => 'nullable|required_without:test_vessel_id|exists:users,id', 'test_vessel_id' => 'nullable|required_without:operator_id|exists:test_vessels,id', 'starts_at' => 'required|date|after_or_equal:now', 'ends_at' => 'required|date|after:starts_at', 'handover_notes' => 'nullable|string|max:3000']);
        foreach (['starts_at', 'ends_at'] as $k) {
            $data[$k] = Carbon::parse($data[$k], config('well_testing.timezone'))->utc()->format('Y-m-d H:i:s');
        }$booking->reserve($r->user(), $data);

        return back()->with('success', 'Resources reserved.');
    }

    public function cancel(Request $r, OperationReservation $reservation)
    {
        $dept = Department::findOrFail($reservation->department_id);
        abort_unless($r->user()->supervises($dept->code), 403);
        $reservation->update(['status' => 'cancelled']);
        app(OperationsAccess::class)->audit($r->user(), 'reservation.cancelled', 'reservation', $reservation->id);

        return back();
    }

    public function certificate(Request $r)
    {
        $d = $r->validate(['test_vessel_id' => 'required|exists:test_vessels,id', 'reference' => 'required|string|max:120', 'issued_on' => 'required|date|before_or_equal:today', 'expires_on' => 'required|date|after:issued_on', 'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', 'notes' => 'nullable|string|max:3000']);
        $this->authorize('update', TestVessel::findOrFail($d['test_vessel_id']));
        unset($d['document']);
        if ($r->hasFile('document')) {
            $d['path'] = $r->file('document')->store('certificates', 'test_logs');
        }$c = EquipmentCertificate::create($d + ['user_id' => $r->user()->id]);
        app(OperationsAccess::class)->audit($r->user(), 'certificate.created', 'equipment', $c->test_vessel_id);

        return back()->with('success', 'Calibration recorded.');
    }

    public function document(EquipmentCertificate $certificate)
    {
        $this->authorize('view', TestVessel::findOrFail($certificate->test_vessel_id));
        abort_unless($certificate->path, 404);

        return response()->download(app(PrivateTestLogs::class)->path($certificate->path));
    }
}
