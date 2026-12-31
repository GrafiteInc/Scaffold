<?php

namespace Tests\Feature\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamsControllerTest extends TestCase
{
    public function test_index()
    {
        $response = $this->get(route('teams'));

        $response->assertOk();
    }

    public function test_index_shows_five_members_a_team_without_a_query_for_each()
    {
        $countQueries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->get(route('teams'))->assertOk();
            DB::disableQueryLog();

            return [count(DB::getQueryLog()), $response->viewData('teams')];
        };

        $members = User::factory()->count(7)->create();
        $newTeam = fn () => Team::factory()->create(['user_id' => $this->user->id])->members()->attach($members);

        $newTeam();
        // The signed-in user keeps its subscription and roles once loaded, so warm those first.
        $countQueries();
        [$forOne] = $countQueries();

        foreach (range(1, 4) as $ignored) {
            $newTeam();
        }
        [$forFive, $teams] = $countQueries();

        $this->assertSame($forOne, $forFive);
        $this->assertCount(5, $teams);
        foreach ($teams as $team) {
            $this->assertSame($members->take(5)->modelKeys(), $team->members->modelKeys());
        }
    }

    public function test_index_paginates_both_lists_separately()
    {
        Team::factory()->count(11)->create(['user_id' => $this->user->id]);
        $this->user->memberships()->attach(
            Team::factory()->count(11)->create(['user_id' => User::factory()->create()->id])
        );

        $response = $this->get(route('teams', ['joined_page' => 2]))->assertOk();

        $this->assertCount(10, $response->viewData('teams'));
        $this->assertCount(1, $response->viewData('memberships'));
    }

    public function test_index_with_subcription()
    {
        $this->withSubscription();

        $response = $this->get(route('teams'));

        $response->assertOk();
        $response->assertSee('Create Team');
    }

    public function test_create()
    {
        $this->withSubscription();

        $response = $this->get(route('teams.create'));

        $response->assertOk();
        $response->assertSee('Create a Team');
        $response->assertSee('Name');
    }

    public function test_store()
    {
        $this->withSubscription();

        $response = $this->post(route('teams.store'), [
            'name' => 'Avengers',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('message', 'Successfully created a team');
    }

    public function test_store_rejects_an_avatar_over_the_upload_limit()
    {
        $this->withSubscription();
        Storage::fake();

        $response = $this->post(route('teams.store'), [
            'name' => 'Avengers',
            'avatar' => UploadedFile::fake()->image('avatar.jpg')->size(10241),
        ]);

        $response->assertSessionHasErrors('avatar');
        $this->assertDatabaseMissing('teams', ['name' => 'Avengers']);
    }

    public function test_edit()
    {
        $this->withSubscription();

        $team = Team::factory()->create([
            'user_id' => $this->user->id,
        ]);

        $response = $this->get(route('teams.edit', [$team->id]));

        $response->assertOk();
    }

    public function test_update()
    {
        $this->withSubscription();

        $team = Team::factory()->create([
            'user_id' => $this->user->id,
        ]);

        $response = $this->put(route('teams.update', [$team->id]), [
            'name' => 'Avengers',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('message', 'Successfully updated');
    }

    public function test_update_rejects_an_avatar_over_the_upload_limit()
    {
        $this->withSubscription();
        Storage::fake();

        $team = Team::factory()->create([
            'user_id' => $this->user->id,
        ]);

        $response = $this->put(route('teams.update', [$team->id]), [
            'name' => 'Avengers',
            'avatar' => UploadedFile::fake()->image('avatar.jpg')->size(10241),
        ]);

        $response->assertSessionHasErrors('avatar');
        $this->assertNull($team->fresh()->avatar);
    }

    public function test_delete()
    {
        $this->withSubscription();

        Notification::fake();

        $user = User::factory()->create();

        $team = Team::factory()->create([
            'user_id' => $this->user->id,
        ]);

        $user->memberships()->attach($team);

        $response = $this->delete(route('teams.destroy', [$team->id]));

        Notification::assertSentTo($user, InAppNotification::class);

        $response->assertStatus(302);
        $response->assertSessionHas('message', 'Successfully deleted');
    }
}
