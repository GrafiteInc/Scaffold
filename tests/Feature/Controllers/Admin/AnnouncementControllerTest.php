<?php

namespace Tests\Feature\Controllers\Admin;

use App\Jobs\DeliverAnnouncement;
use App\Jobs\SendAnnouncement;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class AnnouncementControllerTest extends TestCase
{
    public function test_create()
    {
        $this->get(route('admin.announcements.create'))->assertOk();
    }

    public function test_store_only_queues_the_announcement()
    {
        Bus::fake();

        $this->post(route('admin.announcements.store'), ['message' => 'We are moving'])
            ->assertRedirect(route('admin.announcements.create'))
            ->assertSessionHas('message');

        Bus::assertDispatched(SendAnnouncement::class, fn ($job) => $job->message === 'We are moving');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_message_is_required()
    {
        Bus::fake();

        $this->post(route('admin.announcements.store'), ['message' => ''])->assertSessionHasErrors('message');

        Bus::assertNothingDispatched();
    }

    public function test_users_are_split_into_batches()
    {
        User::factory()->count(SendAnnouncement::BATCH_SIZE)->create();
        Bus::fake([DeliverAnnouncement::class]);

        (new SendAnnouncement('Hello'))->handle();

        Bus::assertDispatchedTimes(DeliverAnnouncement::class, 2);
        $ids = Bus::dispatched(DeliverAnnouncement::class)->flatMap->userIds;
        $this->assertEqualsCanonicalizing(User::pluck('id')->all(), $ids->all());
    }

    public function test_everyone_gets_it_once_even_when_a_job_is_retried()
    {
        User::factory()->count(3)->create();
        $announcement = new SendAnnouncement('Hello');

        $announcement->handle();
        $announcement->handle();

        $this->assertDatabaseCount('notifications', 4);
        User::all()->each(function (User $user) {
            $notification = $user->notifications()->sole();
            $this->assertSame('Hello', $notification->data['message']);
            $this->assertTrue($notification->data['is_important']);
        });
    }

    public function test_one_failing_user_does_not_hold_up_the_batch()
    {
        $users = User::factory()->count(2)->create();
        $failed = false;

        DatabaseNotification::creating(function ($notification) use ($users, &$failed) {
            if (! $failed && $notification->notifiable_id == $users[0]->id) {
                $failed = true;

                throw new \RuntimeException('nope');
            }
        });

        $job = new DeliverAnnouncement((new SendAnnouncement('Hello'))->announcementId, 'Hello', $users->modelKeys());

        try {
            $job->handle();
            $this->fail('The job should fail so the queue retries it.');
        } catch (\RuntimeException) {
            $this->assertSame(1, $users[1]->notifications()->count());
        }

        $job->handle();

        $this->assertSame(1, $users[0]->notifications()->count());
        $this->assertSame(1, $users[1]->notifications()->count());
    }
}
