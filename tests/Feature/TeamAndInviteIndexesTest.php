<?php

namespace Tests\Feature;

use App\Models\Invite;
use App\Models\Team;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class TeamAndInviteIndexesTest extends TestCase
{
    public function test_indexes_exist()
    {
        $this->assertTrue(Schema::hasIndex('teams', ['user_id']));
        $this->assertTrue(Schema::hasIndex('teams', ['uuid'], 'unique'));
        $this->assertTrue(Schema::hasIndex('invites', ['model_id']));
        $this->assertTrue(Schema::hasIndex('invites', ['token'], 'unique'));
        $this->assertTrue(Schema::hasIndex('invites', ['user_id', 'model_id', 'email']));
    }

    public function test_migrating_fills_missing_team_uuids()
    {
        $migration = $this->migration();
        $migration->down();
        $teams = Team::factory()->count(2)->create(['uuid' => null]);

        $migration->up();

        $this->assertCount(2, Team::findMany($teams->modelKeys())->pluck('uuid')->filter()->unique());
    }

    public function test_migrating_stops_on_duplicates_without_changing_anything()
    {
        $migration = $this->migration();
        $migration->down();
        $team = Team::factory()->create(['uuid' => null]);
        Invite::factory()->count(2)->create(['token' => 'same']);

        try {
            $migration->up();
            $this->fail('Duplicate tokens should stop the migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('invites.token', $exception->getMessage());
        }

        $this->assertNull($team->fresh()->uuid);
        $this->assertFalse(Schema::hasIndex('teams', ['user_id']));
        $this->assertSame(2, Invite::count());
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_30_000002_add_indexes_to_teams_and_invites_tables.php');
    }
}
