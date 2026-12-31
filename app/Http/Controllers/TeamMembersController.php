<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamInviteRequest;
use App\Http\Requests\TeamMemberUpdateRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TeamMembersController extends Controller
{
    public $service;

    public function __construct(TeamService $service)
    {
        $this->service = $service;
    }

    /**
     * Display the specified team.
     *
     * @param  string  $uuid
     * @return View
     */
    public function show($uuid)
    {
        $team = $this->service->findByUuid($uuid);

        abort_unless($team->hasActiveSubscription() || $team->user->onTrial(), 403, 'Team does not have an active subscription.');

        abort_unless(Gate::allows('team-member', $team), 403, 'You are not a member of this team.');

        return view('teams.show')->with(compact('team'));
    }

    /**
     * Edit a team member.
     *
     * @return RedirectResponse|View
     */
    public function editMember(Team $team, User $member)
    {
        abort_unless($team->hasActiveSubscription() || $team->user->onTrial(), 403, 'Team does not have an active subscription.');

        if (! Gate::allows('team-manager', $team)) {
            return redirect()->route('teams.show', $team->uuid);
        }

        $teamLink = $team->route();
        $member = $team->members->find($member->id);

        abort_if(is_null($member), 404);

        return view('teams.member-edit')->with(compact('teamLink', 'member', 'team'));
    }

    /**
     * Update a members information.
     *
     * @return RedirectResponse
     */
    public function updateMember(TeamMemberUpdateRequest $request, Team $team, User $member)
    {
        abort_unless($team->hasActiveSubscription() || $team->user->onTrial(), 403, 'Team does not have an active subscription.');

        abort_unless(Gate::allows('team-manager', $team), 403, 'You do not have permission to do this.');

        $membership = $team->members->find($member->id)?->membership;

        abort_if(is_null($membership), 404);

        $route = $team->route();

        try {
            if ($this->service->updateMember($membership, $member, $team, $request->validated())) {
                return redirect($route)->withMessage('Successfully updated');
            }

            return redirect($route)->withMessage('Failed to update');
        } catch (Exception $e) {
            return redirect($route)->withErrors($e->getMessage());
        }
    }

    /**
     * Invite a member.
     *
     * @return RedirectResponse
     */
    public function inviteMember(TeamInviteRequest $request, Team $team)
    {
        abort_unless(Gate::allows('team-manager', $team), 403, 'You do not have permission to do this.');

        $route = $team->route();

        try {
            if ($this->service->invite($team, $request->validated('email'))) {
                return redirect($route)->with('message', 'Successfully sent invite');
            }

            return redirect($route)->withErrors(['Failed to send invite']);
        } catch (Exception $e) {
            return redirect($route)->withErrors($e->getMessage());
        }
    }

    /**
     * Leave the team.
     *
     * @return RedirectResponse
     */
    public function leave(Team $team)
    {
        abort_unless(Gate::allows('team-member', $team), 403, 'You are not a member of this team.');

        try {
            if ($this->service->leave($team)) {
                return redirect()->route('teams')->with('message', 'Success, your membership was removed');
            }

            return redirect()->route('teams')->withErrors(['Failed to remove membership']);
        } catch (Exception $e) {
            return redirect()->route('teams')->withErrors($e->getMessage());
        }
    }

    /**
     * Remove a team member.
     *
     * @return RedirectResponse
     */
    public function removeMember(Team $team, User $member)
    {
        abort_unless(Gate::allows('team-admin', $team), 403, 'You do not have permission to do this.');

        $route = $team->route();

        try {
            $result = $this->service->remove($member, $team);

            if ($result) {
                return redirect($route)->with('message', 'Success, the member was removed');
            }

            return redirect($route)->withErrors(['Failed to remove member']);
        } catch (Exception $e) {
            return redirect($route)->withErrors($e->getMessage());
        }
    }
}
