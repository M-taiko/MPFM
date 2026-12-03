<?php

namespace App\Services;

use App\Models\OilField;
use App\Models\OilString;
use App\Models\Tower;

class AssetOverview
{
    public function build(): array
    {
        return [
            'fields' => OilField::count(),
            'towers' => Tower::whereHas('oilField')->count(),
            'wells' => OilString::whereHas('tower.oilField')->count(),
            'activeWells' => OilString::active()->whereHas('tower.oilField')->count(),
            'types' => OilField::selectRaw("COALESCE(environment, 'unclassified') as environment, count(*) as total")
                ->groupBy('environment')->pluck('total', 'environment'),
            'siteTypes' => Tower::whereHas('oilField')->selectRaw('tower_type, count(*) as total')->groupBy('tower_type')->pluck('total', 'tower_type'),
            'list' => OilField::withCount(['towers', 'oilStrings'])->orderBy('name')->limit(6)->get(),
        ];
    }
}
