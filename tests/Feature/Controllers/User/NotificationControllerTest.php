<?php

namespace Tests\Feature\Controllers\User;

use App\Livewire\NotificationBadge;
use App\Models\DatabaseNotification;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    public function test_index()
    {
        $response = $this->get(route('user.notifications'));

        $response->assertOk();
    }

    public function test_index_is_paginated_newest_first()
    {
        $notifications = DatabaseNotification::factory(26)->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
        ]);

        $page = $this->get(route('user.notifications'))->assertOk()->viewData('notifications');

        $this->assertCount(25, $page);
        $this->assertSame(26, $page->total());
        $this->assertSame($notifications->last()->id, $page->first()->id);
    }

    public function test_a_page_that_no_longer_exists_goes_to_the_last_one()
    {
        DatabaseNotification::factory()->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
        ]);

        $this->get(route('user.notifications', ['page' => 2]))
            ->assertRedirect(route('user.notifications', ['page' => 1]));
    }

    public function test_someone_elses_notification_is_not_found()
    {
        $notification = DatabaseNotification::factory()->create([
            'notifiable_id' => User::factory()->create()->id,
            'notifiable_type' => User::class,
        ]);

        $this->post(route('user.notifications.read', [$notification->id]))->assertNotFound();
        $this->delete(route('user.notifications.destroy', [$notification->id]))->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_unread_badge_counts_without_loading_notifications()
    {
        DatabaseNotification::factory(3)->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
            'read_at' => null,
        ]);
        $loaded = 0;
        DatabaseNotification::retrieved(function () use (&$loaded) {
            $loaded++;
        });
        \Illuminate\Notifications\DatabaseNotification::retrieved(function () use (&$loaded) {
            $loaded++;
        });

        Livewire::test(NotificationBadge::class)->assertSet('count', 3);

        $this->assertSame(0, $loaded);
    }

    public function test_mark_as_read()
    {
        $notification = DatabaseNotification::factory()->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
        ]);

        $response = $this->post(route('user.notifications.read', [$notification->id]));

        $response->assertStatus(302);
        $this->assertTrue(! is_null($notification->fresh()->read_at));
    }

    public function test_delete()
    {
        $notification = DatabaseNotification::factory()->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
        ]);

        $response = $this->delete(route('user.notifications.destroy', [$notification->id]));

        $response->assertStatus(302);
        $this->assertEquals(0, DatabaseNotification::where('notifiable_id', $this->user->id)->count());
    }

    public function test_delete_all()
    {
        $notification = DatabaseNotification::factory(4)->create([
            'notifiable_id' => $this->user->id,
            'notifiable_type' => User::class,
        ]);

        $response = $this->delete(route('user.notifications.clear'));

        $response->assertStatus(302);
        $this->assertEquals(0, DatabaseNotification::where('notifiable_id', $this->user->id)->count());
    }
}
