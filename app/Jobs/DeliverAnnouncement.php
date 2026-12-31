<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Delivers an announcement to one batch of users.
 *
 * Each user's notification id is derived from the announcement, so a retry
 * skips whoever already has it instead of notifying them twice.
 */
class DeliverAnnouncement implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 3;

    public $backoff = 30;

    /**
     * Seconds. Keep below the queue connection's retry_after.
     */
    public $timeout = 180;

    /**
     * @param  array<int, int>  $userIds
     */
    public function __construct(
        public string $announcementId,
        public string $message,
        public array $userIds,
    ) {}

    public function handle(): void
    {
        $ids = collect($this->userIds)->mapWithKeys(fn ($userId) => [$userId => $this->notificationId($userId)]);
        $delivered = DatabaseNotification::query()->whereIn('id', $ids->values())->pluck('id')->flip();
        $failure = null;

        User::query()
            ->with('pushSubscriptions')
            ->findMany($ids->reject(fn ($id) => $delivered->has($id))->keys())
            ->each(function (User $user) use ($ids, &$failure) {
                $notification = new InAppNotification($this->message);
                $notification->isImportant();
                $notification->id = $ids[$user->id];

                try {
                    $user->notifyNow($notification);
                } catch (Throwable $exception) {
                    // Don't let one user hold up the rest of the batch.
                    report($exception);
                    $failure ??= $exception;
                }
            });

        // Retry for whoever was missed.
        if ($failure) {
            throw $failure;
        }
    }

    protected function notificationId(int $userId): string
    {
        return Uuid::uuid5($this->announcementId, (string) $userId)->toString();
    }
}
