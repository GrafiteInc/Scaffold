<?php

namespace App\Http\Controllers;

use App\Models\Invite;
use App\Notifications\UserInviteEmail;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

class ResendInviteController extends Controller
{
    /**
     * Resend the invitation.
     *
     * @return RedirectResponse
     */
    public function __invoke(Invite $invite)
    {
        abort_unless(Gate::allows('manage-invite', $invite), 403, 'You do not have permission to do this.');

        try {
            Notification::route('mail', $invite->email)
                ->notify(new UserInviteEmail(
                    $invite->email,
                    $invite->from,
                    $invite->message,
                    $invite->token
                ));

            return redirect()->back()->withMessage('Invitation was resent');
        } catch (Exception $e) {
            return redirect()->back()->withErrors(['Invitation was unable to be resent']);
        }
    }
}
