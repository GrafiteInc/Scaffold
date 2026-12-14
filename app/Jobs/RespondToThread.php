<?php

namespace App\Jobs;

use App\Models\Thread;
use App\Services\ConversationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Has the Assistant answer what's waiting in a thread, off the web request,
 * so a slow provider never holds a web worker. The chat polls until the
 * reply lands.
 *
 * One per thread at a time: the chat re-dispatches on every poll, and the
 * unique lock makes that a no-op while a job is queued or running, but
 * recovers a thread whose job was lost.
 */
class RespondToThread implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 1;

    public $failOnTimeout = true;

    /**
     * Seconds. Room for each provider in the failover list to time out once.
     * The queue connection's retry_after must stay above this.
     */
    public $timeout;

    /**
     * Seconds the unique lock outlives a job that died without releasing it.
     */
    public $uniqueFor;

    public function __construct(public Thread $thread)
    {
        $this->timeout = (int) config('conversation.timeout') * 2 + 30;
        $this->uniqueFor = $this->timeout + 30;
    }

    public function uniqueId(): string
    {
        return (string) $this->thread->id;
    }

    public function handle(ConversationService $conversation): void
    {
        $conversation->respond($this->thread);
    }

    /**
     * A timeout or crash still answers the thread, so the chat stops waiting.
     */
    public function failed(?Throwable $exception): void
    {
        app(ConversationService::class)->fail($this->thread, $exception);
    }
}
