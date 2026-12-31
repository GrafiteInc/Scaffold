<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Fans an announcement out to every user, a batch per DeliverAnnouncement job,
 * so neither the admin's request nor any one job holds the whole users table.
 */
class SendAnnouncement implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const BATCH_SIZE = 100;

    /**
     * Identifies this announcement across retries, see DeliverAnnouncement.
     */
    public string $announcementId;

    public function __construct(public string $message)
    {
        $this->announcementId = (string) Str::uuid();
    }

    public function handle(): void
    {
        User::query()
            ->select('id')
            ->chunkById(self::BATCH_SIZE, fn ($users) => DeliverAnnouncement::dispatch(
                $this->announcementId,
                $this->message,
                $users->modelKeys(),
            ));
    }
}
