<?php

namespace Tests\Feature\Controllers\Api;

use App\Ai\Agents\Assistant;
use App\Jobs\RespondToThread;
use App\Jobs\SummarizeThread;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Tests\ApiTestCase;

class ChatControllerTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake([SummarizeThread::class]);
    }

    public function test_converse_starts_a_thread()
    {
        Sanctum::actingAs($this->user);
        Assistant::fake(['Hello from the API.']);

        $response = $this->postJson(route('api.chat'), ['message' => 'hello']);

        $response->assertOk();
        $response->assertJsonPath('data.role', 'assistant');
        $response->assertJsonPath('data.content', 'Hello from the API.');
        $response->assertJsonPath('data.channel', 'api');
        $this->assertSame($this->user->activeThread()->id, $response->json('thread.id'));
    }

    public function test_converse_continues_the_given_thread()
    {
        Sanctum::actingAs($this->user);
        Assistant::fake(['Back to it.']);

        $old = Thread::factory()->closed()->create(['user_id' => $this->user->id]);

        $response = $this->postJson(route('api.chat'), ['message' => 'where were we?', 'thread_id' => $old->id]);

        $response->assertOk();
        $response->assertJsonPath('thread.id', $old->id);
        $response->assertJsonPath('thread.status', Thread::STATUS_OPEN);
    }

    public function test_converse_can_start_a_new_thread()
    {
        Sanctum::actingAs($this->user);
        Assistant::fake(['Fresh start.']);

        $active = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->create(['thread_id' => $active->id]);

        $response = $this->postJson(route('api.chat'), ['message' => 'a different topic', 'new' => true]);

        $this->assertNotSame($active->id, $response->json('thread.id'));
    }

    public function test_converse_rejects_someone_elses_thread()
    {
        Sanctum::actingAs($this->user);
        Assistant::fake()->preventStrayPrompts();

        $theirs = Thread::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->postJson(route('api.chat'), ['message' => 'hi', 'thread_id' => $theirs->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('thread_id');
    }

    public function test_converse_requires_a_message()
    {
        Sanctum::actingAs($this->user);

        $this->postJson(route('api.chat'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }

    public function test_threads()
    {
        Sanctum::actingAs($this->user);

        Thread::factory()->count(2)->create(['user_id' => $this->user->id]);
        Thread::factory()->create(['user_id' => User::factory()->create()->id]);

        $response = $this->getJson(route('api.chat.threads'));

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
    }

    public function test_async_queues_the_reply()
    {
        Sanctum::actingAs($this->user);
        Bus::fake([RespondToThread::class]);
        Assistant::fake()->preventStrayPrompts();

        $response = $this->postJson(route('api.chat'), ['message' => 'hello', 'async' => true])
            ->assertStatus(202)
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.content', 'hello')
            ->assertJsonPath('awaiting_reply', true);

        $threadId = $response->json('thread.id');
        $this->assertSame($threadId, $response->json('data.thread_id'));
        Bus::assertDispatched(RespondToThread::class, fn ($job) => $job->thread->id === $threadId);
    }

    public function test_async_refuses_a_second_message_while_a_reply_is_pending()
    {
        Sanctum::actingAs($this->user);
        Bus::fake([RespondToThread::class]);

        $threadId = $this->postJson(route('api.chat'), ['message' => 'hello', 'async' => true])->json('thread.id');

        $this->postJson(route('api.chat'), ['message' => 'and?', 'async' => true])->assertStatus(409);
        $this->postJson(route('api.chat'), ['message' => 'and?', 'async' => true, 'thread_id' => $threadId])->assertStatus(409);

        $this->assertSame(1, ThreadMessage::count());

        $this->postJson(route('api.chat'), ['message' => 'other', 'async' => true, 'new' => true])->assertStatus(202);
    }

    public function test_messages_show_the_reply_once_it_lands()
    {
        Sanctum::actingAs($this->user);
        Bus::fake([RespondToThread::class]);
        Assistant::fake(['Here you go.']);

        $sent = $this->postJson(route('api.chat'), ['message' => 'hello', 'async' => true]);
        $url = route('api.chat.threads.messages', $sent->json('thread.id'));

        // Polling doesn't queue a second reply while the first may still be running...
        $this->getJson($url)->assertOk()->assertJsonPath('awaiting_reply', true)->assertJsonCount(1, 'data');
        Bus::assertDispatchedTimes(RespondToThread::class, 1);

        // ...but does once the job must have been lost.
        $this->travel((new RespondToThread(new Thread))->uniqueFor + 1)->seconds();
        $this->getJson($url)->assertOk()->assertJsonPath('awaiting_reply', true);
        Bus::assertDispatchedTimes(RespondToThread::class, 2);

        app()->call([new RespondToThread(Thread::find($sent->json('thread.id'))), 'handle']);

        $this->getJson($url.'?after='.$sent->json('data.id'))
            ->assertOk()
            ->assertJsonPath('awaiting_reply', false)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'Here you go.');
        Bus::assertDispatchedTimes(RespondToThread::class, 2);
    }

    public function test_messages_of_someone_elses_thread_are_not_found()
    {
        Sanctum::actingAs($this->user);
        Bus::fake([RespondToThread::class]);

        $theirs = Thread::factory()->create(['user_id' => User::factory()->create()->id]);
        ThreadMessage::factory()->create(['thread_id' => $theirs->id]);

        $this->getJson(route('api.chat.threads.messages', $theirs))->assertNotFound();
        Bus::assertNotDispatched(RespondToThread::class);
    }

    public function test_requires_authentication()
    {
        $this->postJson(route('api.chat'), ['message' => 'hi'])->assertUnauthorized();
    }

    public function test_disabled()
    {
        Sanctum::actingAs($this->user);
        config(['conversation.enabled' => false]);

        $this->getJson(route('api.chat.threads'))->assertNotFound();
    }
}
