<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\ApiChatRequest;
use App\Http\Resources\ThreadMessageResource;
use App\Http\Resources\ThreadResource;
use App\Jobs\RespondToThread;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Services\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChatController extends ApiController
{
    public function __construct(public ConversationService $service) {}

    /**
     * List chat threads.
     *
     * The user's conversations with the assistant, most recent first.
     *
     * @return AnonymousResourceCollection
     */
    public function threads()
    {
        abort_unless($this->service->enabled(), 404);

        return ThreadResource::collection(
            $this->user()->threads()->latest('last_message_at')->paginate(25)
        );
    }

    /**
     * Send a chat message.
     *
     * Records the message and returns the assistant's reply. Pass `thread_id`
     * to continue a thread, or `new` to start one; with neither, the message
     * joins the active thread unless it has gone idle or changed subject.
     *
     * The request waits for the reply, which can take a while. Pass `async` to
     * get a 202 with your own message instead, then poll the thread's messages
     * until `awaiting_reply` is false. One reply is produced at a time: an async
     * message sent while one is pending gets a 409. Working out the subject may
     * itself take a few seconds, so pass `thread_id` or `new` for a quick answer.
     *
     * @return JsonResponse
     */
    public function converse(ApiChatRequest $request)
    {
        abort_unless($this->service->enabled(), 404);

        $options = [
            'thread' => $request->filled('thread_id') ? $this->user()->threads()->find($request->validated('thread_id')) : null,
            'new' => $request->boolean('new'),
        ];

        if ($request->boolean('async')) {
            return $this->converseLater($request->validated('message'), $options);
        }

        $reply = $this->service->converse($this->user(), $request->validated('message'), ThreadMessage::CHANNEL_API, $options);

        return response()->json([
            'data' => new ThreadMessageResource($reply),
            'thread' => new ThreadResource($reply->thread),
        ]);
    }

    /**
     * List a thread's messages.
     *
     * The latest 100, oldest first. Pass `after` with a message id to get only
     * newer ones. While `awaiting_reply` is true the assistant is still working:
     * poll every couple of seconds.
     *
     * @return JsonResponse
     */
    public function messages(Request $request, int $thread)
    {
        abort_unless($this->service->enabled(), 404);

        $request->validate(['after' => ['nullable', 'integer', 'min:0']]);

        $thread = $this->user()->threads()->findOrFail($thread);
        $awaitingReply = $thread->isAwaitingReply();

        // Recovers a lost job; a no-op while one is queued or running.
        if ($awaitingReply) {
            RespondToThread::dispatch($thread);
        }

        $messages = $thread->recentMessages(100, afterId: $request->integer('after') ?: null);

        return response()->json([
            'data' => ThreadMessageResource::collection($messages),
            'thread' => new ThreadResource($thread),
            'awaiting_reply' => $awaitingReply,
        ]);
    }

    /**
     * Record the message and have the queue answer it.
     *
     * @param  array{thread: ?Thread, new: bool}  $options
     */
    protected function converseLater(string $text, array $options): JsonResponse
    {
        $current = $options['thread'] ?? ($options['new'] ? null : $this->user()->activeThread());

        abort_if((bool) $current?->isAwaitingReply(), 409, __('conversation.awaiting_reply'));

        $message = $this->service->receive($this->user(), $text, ThreadMessage::CHANNEL_API, $options);

        RespondToThread::dispatch($message->thread);

        return response()->json([
            'data' => new ThreadMessageResource($message),
            'thread' => new ThreadResource($message->thread),
            'awaiting_reply' => true,
        ], 202);
    }
}
