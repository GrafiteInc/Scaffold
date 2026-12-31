<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Invite;
use App\Notifications\StandardEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class InvitesController extends Controller
{
    /**
     * Display a listing of invites.
     *
     * @return View
     */
    public function index(Request $request)
    {
        $invites = $request->user()->invites;

        return view('user.invites.index')->with(compact('invites'));
    }

    /**
     * Accept an invite.
     *
     * @return RedirectResponse
     */
    public function accept(Request $request, Invite $invite)
    {
        abort_unless($invite->isFor($request->user()), 404);
        abort_unless(in_array($invite->relationship, Invite::RELATIONSHIPS, true), 404);

        $relationship = $invite->relationship;

        $request->user()->$relationship()->syncWithoutDetaching([$invite->model_id]);

        activity('Invite accepted.');

        if ($invite->delete()) {
            return redirect()->back()->withMessage('Invitation accepted');
        }

        return redirect()->back()->withErrors(['Unable to accept the inviation']);
    }

    /**
     * Reject an invite.
     *
     * @return RedirectResponse
     */
    public function reject(Request $request, Invite $invite)
    {
        abort_unless($invite->isFor($request->user()), 404);

        $subject = 'Invitation Rejected';
        $message = "{$invite->email} politely rejected your inviation.";

        activity($message);

        Notification::route('mail', $invite->from->email)
            ->notify(new StandardEmail(
                $invite->from->email,
                $subject,
                $message
            ));

        if ($invite->delete()) {
            return redirect()->back()->withMessage('Invitation rejected');
        }

        return redirect()->back()->withErrors(['Unable to reject the inviation']);
    }
}
