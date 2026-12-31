<?php

namespace Tests\Feature\Controllers\Admin;

use App\Jobs\RetryFailedJobs;
use App\Models\FailedJob;
use App\Models\Job;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QueueControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();

        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }
    }

    public function test_index_shows_queued_and_failed_job_counts()
    {
        Job::factory()->count(2)->create();
        FailedJob::factory()->create([
            'exception' => 'Index failure',
        ]);

        $response = $this->get(route('admin.queue.index'));

        $response->assertOk();
        $response->assertSee('Queued Jobs: 2');
        $response->assertSee('Failed Jobs: 1');
        $response->assertSee('Index failure');
    }

    public function test_index_lists_only_next_ten_queued_jobs()
    {
        foreach (range(1, 11) as $index) {
            Job::factory()->create([
                'payload' => '{"displayName":"Queued-'.$index.'"}',
            ]);
        }

        $response = $this->get(route('admin.queue.index'));

        $response->assertOk();
        $response->assertSee('Queued-1');
        $response->assertSee('Queued-10');
        $response->assertDontSee('Queued-11');
    }

    public function test_index_paginates_failed_jobs_without_reading_payloads_or_whole_traces()
    {
        FailedJob::factory()->count(26)->create([
            'payload' => json_encode(['displayName' => 'App\\Jobs\\Import', 'data' => ['command' => 'secret-token']]),
            'exception' => str_repeat('x', 5000),
        ]);

        $response = $this->get(route('admin.queue.index', ['failed_page' => 1]))
            ->assertOk()
            ->assertSee('Failed Jobs: 26')
            ->assertSee('App\Jobs\Import')
            ->assertDontSee('secret-token');

        $page = $response->viewData('failedJobs');
        $this->assertCount(25, $page);
        $this->assertSame(150, strlen($page->first()->exception));
        $this->assertObjectNotHasProperty('payload', $page->first());
    }

    public function test_index_goes_to_the_last_page_when_the_page_is_gone()
    {
        FailedJob::factory()->create();

        $this->get(route('admin.queue.index', ['failed_page' => 2]))
            ->assertRedirect(route('admin.queue.index', ['failed_page' => 1]));
    }

    public function test_show_has_the_whole_exception_but_not_the_payload()
    {
        $job = FailedJob::factory()->create([
            'payload' => json_encode(['displayName' => 'Import', 'data' => ['command' => 'secret-token']]),
            'exception' => str_repeat('x', 500).' the end',
        ]);

        $this->get(route('admin.queue.show', $job->id))
            ->assertOk()
            ->assertSee('Import')
            ->assertSee('the end')
            ->assertDontSee('secret-token');

        $this->get(route('admin.queue.show', $job->id + 1))->assertNotFound();
    }

    public function test_retry_all_is_queued()
    {
        Bus::fake();
        FailedJob::factory()->count(2)->create();

        $this->post(route('admin.queue.retry-all'))
            ->assertRedirect()
            ->assertSessionHas('message', 'Retrying all failed jobs.');

        Bus::assertDispatched(RetryFailedJobs::class, fn ($job) => $job->throughId === FailedJob::max('id'));
    }

    public function test_retry_all_puts_the_jobs_back_on_their_queues()
    {
        FailedJob::factory()->count(RetryFailedJobs::BATCH_SIZE + 1)->create(['queue' => 'emails']);
        $lastId = FailedJob::max('id');
        $later = FailedJob::factory()->create();

        (new RetryFailedJobs($lastId))->handle();

        $this->assertSame([$later->id], FailedJob::pluck('id')->all());
        $this->assertSame(RetryFailedJobs::BATCH_SIZE + 1, Job::where('queue', 'emails')->count());
    }

    public function test_retry_retries_single_failed_job_by_uuid()
    {
        $failedJob = FailedJob::factory()->create([
            'uuid' => 'f3a4526e-98fa-4fb4-8d8b-2d90c3cd12e7',
        ]);

        Artisan::spy();

        $response = $this->post(route('admin.queue.retry', [$failedJob->uuid]));

        $response->assertRedirect();
        $response->assertSessionHas('message', 'Failed job retry queued.');

        Artisan::shouldHaveReceived('call')
            ->once()
            ->with('queue:retry', [
                'id' => [$failedJob->uuid],
            ]);
    }

    public function test_destroy_queued_job_removes_single_job()
    {
        $job = Job::factory()->create();

        $response = $this->delete(route('admin.queue.queued.destroy', [$job->id]));

        $response->assertRedirect();
        $response->assertSessionHas('message', 'Queued job deleted.');
        $this->assertDatabaseMissing('jobs', ['id' => $job->id]);
    }

    public function test_destroy_all_queued_jobs_removes_all_jobs()
    {
        Job::factory()->count(3)->create();

        $response = $this->delete(route('admin.queue.queued.destroy-all'));

        $response->assertRedirect();
        $response->assertSessionHas('message', 'Deleted all queued jobs.');
        $this->assertDatabaseCount('jobs', 0);
    }
}
