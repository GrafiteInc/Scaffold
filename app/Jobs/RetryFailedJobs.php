<?php

namespace App\Jobs;

use App\Models\FailedJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;

/**
 * Puts every failed job up to $throughId back on its queue, a batch at a
 * time. The limit is set when Retry All is pressed, so a job that fails again
 * straight away isn't picked up a second time.
 *
 * One at a time: two running together could push the same job twice.
 */
class RetryFailedJobs implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const BATCH_SIZE = 100;

    public $tries = 1;

    /**
     * Seconds. Keep below the queue connection's retry_after. Anything not
     * reached in time is still a failed job, ready for another Retry All.
     */
    public $timeout = 180;

    public $uniqueFor = 210;

    public function __construct(public int $throughId) {}

    public function handle(): void
    {
        FailedJob::query()
            ->select('id', 'uuid')
            ->where('id', '<=', $this->throughId)
            ->chunkById(self::BATCH_SIZE, function ($jobs) {
                // By uuid: the database-uuids failed job driver doesn't know the numeric ids.
                Artisan::call('queue:retry', ['id' => $jobs->pluck('uuid')->all()]);
            });
    }
}
