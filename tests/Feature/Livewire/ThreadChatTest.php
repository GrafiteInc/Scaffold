<?php

namespace Tests\Feature\Livewire;

use App\Ai\Agents\Assistant;
use App\Jobs\RespondToThread;
use App\Jobs\SummarizeThread;
use App\Livewire\ThreadChat;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Models\User;
use App\Services\ConversationService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ThreadChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake([SummarizeThread::class]);
    }

    public function test_sending_queues_the_reply_and_shows_the_typing_indicator()
    {
        Bus::fake([SummarizeThread::class, RespondToThread::class]);

        $component = Livewire::test(ThreadChat::class)
            ->assertSee('Ask anything, or tell me what to do.')
            ->set('message', 'what is my email?')
            ->call('send')
            ->assertSet('message', '')
            ->assertSee('what is my email?')
            ->assertSeeHtml('thread-chat-typing')
            ->assertSeeHtml('wire:poll.2s="checkForReply"');

        $thread = $this->user->activeThread();
        $component->assertSet('threadId', $thread->id);

        Bus::assertDispatched(RespondToThread::class, fn ($job) => $job->thread->is($thread));
    }

    public function test_no_livewire_expression_contains_await()
    {
        // Livewire takes "await" anywhere in an expression as async code, and
        // then never calls a bare method: wire:poll="awaitReply" did nothing.
        $views = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file) => preg_match('/wire:[\w.:-]+="[\w$]*await[\w$]*"/i', $file->getContents()))
            ->map->getRelativePathname()
            ->values()
            ->all();

        $this->assertSame([], $views);
    }

    public function test_the_queued_reply_shows_up()
    {
        Assistant::fake(['Your email is on file.']);

        // phpunit runs the queue sync, so the job has answered by the time send() returns.
        Livewire::test(ThreadChat::class)
            ->set('message', 'what is my email?')
            ->call('send')
            ->assertSee('what is my email?')
            ->assertSee('Your email is on file.')
            ->assertDontSeeHtml('thread-chat-typing')
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_sending_is_refused_while_a_reply_is_pending()
    {
        Bus::fake([SummarizeThread::class, RespondToThread::class]);

        $thread = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->create(['thread_id' => $thread->id, 'content' => 'first']);

        Livewire::test(ThreadChat::class, ['thread' => $thread])
            ->set('message', 'second')
            ->call('send')
            ->assertHasErrors(['message' => __('conversation.awaiting_reply')]);

        $this->assertSame(['first'], $thread->messages()->pluck('content')->all());
        Bus::assertNotDispatched(RespondToThread::class);
    }

    public function test_polling_requeues_a_pending_reply()
    {
        Assistant::fake(['Got it.']);

        $thread = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->create(['thread_id' => $thread->id]);

        Livewire::test(ThreadChat::class, ['thread' => $thread])
            ->assertSeeHtml('thread-chat-typing')
            ->call('checkForReply')
            ->assertSee('Got it.')
            ->assertDontSeeHtml('thread-chat-typing');
    }

    public function test_a_failed_reply_job_answers_with_an_apology()
    {
        $thread = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->create(['thread_id' => $thread->id]);

        (new RespondToThread($thread))->failed(new RuntimeException('Timed out'));

        $reply = $thread->lastAssistantMessage();
        $this->assertSame(__('conversation.failed'), $reply->content);
        $this->assertTrue($reply->meta['fallback']);
        $this->assertStringContainsString('Timed out', $reply->meta['error']);
        $this->assertTrue($thread->unansweredMessages()->isEmpty());

        // Nothing left to answer: a second failure adds nothing.
        $this->assertNull(app(ConversationService::class)->fail($thread));
    }

    public function test_a_new_chat_starts_a_new_thread_even_with_one_active()
    {
        Assistant::fake(['Hi.']);

        $active = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->create(['thread_id' => $active->id]);

        $component = Livewire::test(ThreadChat::class)
            ->set('message', 'something new')
            ->call('send');

        $this->assertNotSame($active->id, $component->get('threadId'));
        $this->assertSame(Thread::CLOSED_EXPLICIT, $active->refresh()->closed_reason);
    }

    public function test_a_closed_thread_is_reopened_by_continuing_it()
    {
        Assistant::fake(['Picking it back up.']);

        $old = Thread::factory()->closed()->create(['user_id' => $this->user->id, 'title' => 'Offsite planning']);

        Livewire::test(ThreadChat::class, ['thread' => $old])
            ->assertSee('Offsite planning')
            ->assertSee('Continue this chat...')
            ->set('message', 'what did we decide?')
            ->call('send');

        $this->assertTrue($old->refresh()->isOpen());
        $this->assertSame(['user', 'assistant'], $old->messages->pluck('role')->all());
    }

    public function test_assistant_markdown_is_rendered_and_html_is_escaped()
    {
        $thread = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->fromAssistant()->create(['thread_id' => $thread->id, 'content' => "**Bold** <script>alert('x')</script>"]);
        ThreadMessage::factory()->create(['thread_id' => $thread->id, 'content' => '<img src=x onerror=alert(1)>']);

        Livewire::test(ThreadChat::class, ['thread' => $thread])
            ->assertSeeHtml('<strong>Bold</strong>')
            ->assertDontSeeHtml('<script>alert')
            ->assertDontSeeHtml('<img src=x');
    }

    public function test_tool_calls_show_as_chips()
    {
        $thread = Thread::factory()->create(['user_id' => $this->user->id]);
        ThreadMessage::factory()->fromAssistant()->create([
            'thread_id' => $thread->id,
            'meta' => ['tool_calls' => [['name' => 'GetMyProfile', 'arguments' => [], 'result' => '{}']]],
        ]);

        Livewire::test(ThreadChat::class, ['thread' => $thread])->assertSee('Get My Profile');
    }

    public function test_someone_elses_thread_cannot_be_opened()
    {
        $theirs = Thread::factory()->create(['user_id' => User::factory()->create()->id]);

        Livewire::test(ThreadChat::class, ['thread' => $theirs])->assertForbidden();
    }

    public function test_the_thread_id_cannot_be_changed_from_the_browser()
    {
        $theirs = Thread::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(ThreadChat::class)->set('threadId', $theirs->id);
    }

    public function test_an_empty_message_is_rejected()
    {
        Livewire::test(ThreadChat::class)
            ->set('message', '')
            ->call('send')
            ->assertHasErrors(['message' => 'required']);
    }
}
