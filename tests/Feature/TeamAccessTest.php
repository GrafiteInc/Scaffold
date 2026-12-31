<?php

namespace Tests\Feature;

use App\Models\Invite;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who may act on a team and its invites. $this->user owns the team.
 */
class TeamAccessTest extends TestCase
{
    protected Team $team;

    protected User $member;

    protected User $manager;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->withSubscription();

        $this->team = Team::factory()->create(['user_id' => $this->user->id]);

        $this->outsider = User::factory()->create();
        $this->member = User::factory()->create();
        $this->manager = User::factory()->create();

        $this->team->members()->attach($this->member, ['team_role' => 'member']);
        $this->team->members()->attach($this->manager, ['team_role' => 'manager']);
    }

    protected function teamInvite(array $attributes = []): Invite
    {
        return Invite::factory()->create($attributes + [
            'user_id' => $this->user->id,
            'relationship' => 'memberships',
            'model_id' => $this->team->id,
        ]);
    }

    public static function peopleWithoutManagement(): array
    {
        return ['outsider' => ['outsider'], 'plain member' => ['member']];
    }

    #[DataProvider('peopleWithoutManagement')]
    public function test_cannot_invite(string $who)
    {
        $this->actingAs($this->{$who})
            ->post(route('teams.members.invite', $this->team), ['email' => $this->outsider->email])
            ->assertForbidden();

        $this->assertDatabaseCount('invites', 0);
    }

    #[DataProvider('peopleWithoutManagement')]
    public function test_cannot_change_a_role(string $who)
    {
        $this->actingAs($this->{$who})
            ->put(route('teams.members.update', [$this->team, $this->member]), ['team_role' => 'manager'])
            ->assertForbidden();

        $this->assertSame('member', $this->team->members()->find($this->member->id)->membership->team_role);
    }

    #[DataProvider('peopleWithoutManagement')]
    public function test_cannot_resend_or_revoke_a_team_invite(string $who)
    {
        $invite = $this->teamInvite();

        $this->actingAs($this->{$who});
        $this->post(route('invite.resend', $invite))->assertForbidden();
        $this->post(route('invite.revoke', $invite))->assertForbidden();

        $this->assertModelExists($invite);
        Notification::assertNothingSent();
    }

    public function test_only_the_owner_can_remove_a_member()
    {
        foreach ([$this->outsider, $this->member, $this->manager] as $user) {
            $this->actingAs($user)
                ->delete(route('teams.members.remove', [$this->team, $this->member]))
                ->assertForbidden();
        }

        $this->assertTrue($this->team->members()->whereKey($this->member->id)->exists());
    }

    public function test_an_outsider_cannot_leave_or_open_the_edit_page()
    {
        $this->actingAs($this->outsider);

        $this->post(route('teams.leave', $this->team))->assertForbidden();
        $this->get(route('teams.members.edit', [$this->team, $this->member]))
            ->assertRedirect(route('teams.show', $this->team->uuid));
    }

    public function test_a_manager_can_invite_change_roles_and_handle_invites()
    {
        $this->actingAs($this->manager);

        $this->post(route('teams.members.invite', $this->team), ['email' => 'new@example.com'])
            ->assertSessionHas('message', 'Successfully sent invite');
        $this->put(route('teams.members.update', [$this->team, $this->member]), ['team_role' => 'manager'])
            ->assertSessionHas('message', 'Successfully updated');

        $invite = Invite::where('email', 'new@example.com')->firstOrFail();

        $this->post(route('invite.resend', $invite))->assertSessionHas('message', 'Invitation was resent');
        $this->post(route('invite.revoke', $invite))->assertSessionHas('message', 'Invitation was revoked');
    }

    public function test_an_unknown_role_is_rejected()
    {
        $this->put(route('teams.members.update', [$this->team, $this->member]), ['team_role' => 'owner'])
            ->assertSessionHasErrors('team_role');
    }

    public function test_updating_someone_who_is_not_on_the_team_is_not_found()
    {
        $this->put(route('teams.members.update', [$this->team, $this->outsider]), ['team_role' => 'manager'])
            ->assertNotFound();
        $this->get(route('teams.members.edit', [$this->team, $this->outsider]))->assertNotFound();
    }

    public function test_an_invite_for_someone_else_cannot_be_accepted_or_rejected()
    {
        $invite = $this->teamInvite(['email' => 'invited@example.com']);

        $this->actingAs($this->outsider);
        $this->post(route('user.invites.accept', $invite))->assertNotFound();
        $this->post(route('user.invites.reject', $invite))->assertNotFound();

        $this->assertModelExists($invite);
        $this->assertFalse($this->outsider->memberships()->exists());
    }

    public function test_an_unverified_address_cannot_claim_its_invite()
    {
        $invite = $this->teamInvite(['email' => $this->outsider->email]);
        $this->outsider->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->outsider)
            ->post(route('user.invites.accept', $invite))
            ->assertNotFound();
    }

    public function test_accepting_ignores_email_case_and_never_duplicates_a_membership()
    {
        $invite = $this->teamInvite(['email' => strtoupper($this->member->email)]);

        $this->actingAs($this->member)
            ->post(route('user.invites.accept', $invite))
            ->assertSessionHas('message', 'Invitation accepted');

        $this->assertSame(1, $this->member->memberships()->count());
    }

    public function test_an_invite_cannot_attach_through_an_arbitrary_relationship()
    {
        $role = Role::factory()->create(['name' => 'super']);
        $invite = $this->teamInvite([
            'email' => $this->outsider->email,
            'relationship' => 'roles',
            'model_id' => $role->id,
        ]);

        $this->actingAs($this->outsider)
            ->post(route('user.invites.accept', $invite))
            ->assertNotFound();

        $this->assertFalse($this->outsider->roles()->exists());
    }

    public function test_app_invites_need_the_invite_permission()
    {
        $invite = Invite::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->outsider)->post(route('invite.revoke', $invite))->assertForbidden();

        $this->assertModelExists($invite);
    }

    public function test_changing_your_email_requires_verifying_it_again()
    {
        $this->put(route('user.update'), [
            'name' => $this->user->name,
            'email' => 'burt@sterlingcooperdraperprice.com',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->user->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($this->user, VerifyEmail::class);
    }

    public function test_saving_settings_without_changing_the_email_keeps_it_verified()
    {
        $this->put(route('user.update'), [
            'name' => 'Burt Cooper',
            'email' => $this->user->email,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->user->fresh()->hasVerifiedEmail());
        Notification::assertNotSentTo($this->user, VerifyEmail::class);
    }
}
