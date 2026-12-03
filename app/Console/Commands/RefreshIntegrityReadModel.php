<?php

namespace App\Console\Commands;

use App\Models\OilString;
use App\Services\Integrity\IntegrityReadModel;
use Illuminate\Console\Command;

class RefreshIntegrityReadModel extends Command
{
    protected $signature = 'integrity:refresh';

    protected $description = 'Rebuild integrity summaries in bounded chunks';

    public function handle(IntegrityReadModel $service): int
    {
        OilString::select('id')->chunkById(100, function ($wells) use ($service) {
            foreach ($wells as $well) {
                $service->refresh($well->id);
            }
        });
        $this->info('Integrity summaries refreshed.');

        return self::SUCCESS;
    }
}
