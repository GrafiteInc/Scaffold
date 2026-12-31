<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\InAppNotification;
use App\Services\ArchiveService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Restores an archive and tells the admin who asked how it went. Safe to run
 * again: rows that are already there are left alone.
 */
class RestoreArchive implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 1;

    public $failOnTimeout = true;

    /**
     * Seconds. Keep below the queue connection's retry_after.
     */
    public $timeout = 210;

    public $uniqueFor = 230;

    public function __construct(public string $file, public User $user) {}

    public function uniqueId(): string
    {
        return $this->file;
    }

    public function handle(ArchiveService $service): void
    {
        $result = $service->restore($this->file);

        $message = "Archive {$this->file}: {$result['restored']} restored, {$result['existing']} already there";

        if ($result['failed']) {
            $message .= ", {$result['failed']} could not be restored";
        }

        activity($message.'.', $this->user);

        $this->notify($message.'.');
    }

    public function failed(?Throwable $exception): void
    {
        $this->notify("Restoring archive {$this->file} did not finish. Restore it again to continue where it stopped.");
    }

    protected function notify(string $message): void
    {
        $notification = new InAppNotification($message);
        $notification->isImportant();

        $this->user->notify($notification);
    }
}
