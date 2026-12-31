<?php

namespace App\Livewire;

use App\Jobs\RespondToThread;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Services\ConversationService;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The chat. Given a thread it continues that thread (reopening it if it was
 * closed); without one it is a new chat, and the first message starts a
 * thread and moves the URL to it.
 *
 * send() records the message and queues RespondToThread, so the message
 * shows up straight away and no web worker waits on the provider. While a
 * reply is pending the view polls checkForReply() behind a typing indicator,
 * and sending is refused so replies stay in order.
 */
class ThreadChat extends Component
{
    #[Locked]
    public ?int $threadId = null;

    public string $message = '';

    public function mount(?Thread $thread = null): void
    {
        if ($thread?->exists) {
            abort_unless($thread->user_id === auth()->id(), 403);

            $this->threadId = $thread->id;
        }
    }

    public function send(ConversationService $conversation): void
    {
        $this->validate(['message' => 'required|string|max:4000']);

        $thread = $this->thread();

        if ($thread?->isAwaitingReply()) {
            $this->addError('message', __('conversation.awaiting_reply'));

            return;
        }

        $message = $conversation->receive(auth()->user(), $this->message, ThreadMessage::CHANNEL_WEB, [
            'thread' => $thread,
            'new' => is_null($thread),
        ]);

        $this->message = '';
        $this->threadId = $message->thread_id;

        RespondToThread::dispatch($message->thread);

        $url = route('chat.show', $message->thread_id);

        $this->js("history.replaceState(null, '', '{$url}')");
    }

    /**
     * Polled while a reply is pending: re-renders, and re-queues the reply if
     * its job was lost (a no-op while one is queued or running).
     *
     * Keep "await" out of the name: Livewire's script takes any expression
     * containing it as async code and then never calls the method.
     */
    public function checkForReply(): void
    {
        $thread = $this->thread();

        if ($thread?->isAwaitingReply()) {
            RespondToThread::dispatch($thread);
        }
    }

    public function thread(): ?Thread
    {
        if (is_null($this->threadId)) {
            return null;
        }

        return auth()->user()->threads()->find($this->threadId);
    }

    public function render()
    {
        $thread = $this->thread();

        return view('livewire.thread-chat', [
            'thread' => $thread,
            'messages' => $thread ? $thread->recentMessages(200) : collect(),
            'awaitingReply' => (bool) $thread?->isAwaitingReply(),
            'timezone' => auth()->user()->timezone ?? config('app.timezone'),
        ]);
    }
}
