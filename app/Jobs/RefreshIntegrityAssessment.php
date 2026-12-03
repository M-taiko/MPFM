<?php

namespace App\Jobs;

use App\Services\Integrity\IntegrityReadModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RefreshIntegrityAssessment implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public function __construct(public int $wellId)
    {
        $this->afterCommit();
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('integrity:'.$this->wellId))->expireAfter(120)->releaseAfter(5)];
    }

    public function handle(IntegrityReadModel $model): void
    {
        $model->refresh($this->wellId);
    }
}
