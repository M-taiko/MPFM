<?php

namespace App\Domains\Stimulation\Http;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Stimulation\Services\StimulationAccess;
use App\Http\Controllers\Controller;

abstract class StimulationBaseController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user() && app(StimulationAccess::class)->can($request->user(), 'view'), 403, 'You do not have access to the Stimulation department.');

            return $next($request);
        });
    }

    protected function access(): StimulationAccess
    {
        return app(StimulationAccess::class);
    }

    protected function allow(string $ability, ?EquipmentPackage $package = null): void
    {
        abort_unless($this->access()->can(auth()->user(), $ability, $package), 403, 'Your stimulation job does not allow this action.');
    }

    /** A package route-binding that must belong to the Stimulation department. */
    protected function stimulationPackage(EquipmentPackage $package): EquipmentPackage
    {
        abort_unless($this->access()->isStimulationPackage($package), 404);

        return $package;
    }
}
