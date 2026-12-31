<?php

namespace App\Http\Controllers;

use App\Models\Invite;
use App\Notifications\StandardEmail;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

class RevokeInviteController extends Controller
{
    /**
     * Delete the invitation.
     *
     * @return RedirectResponse
     */
    public function __invoke(Invite $invite)
    {
        abort_unless(Gate::allows('manage-invite', $invite), 403, 'You do not have permission to do this.');

        try {
            $email = $invite->email;
            $subject = 'Invitation Deleted';
            $message = "Your invitation from {$invite->from->name} has been removed.";

            Notification::route('mail', $invite->email)
                ->notify(new StandardEmail($email, $subject, $message));

            $invite->delete();

            return redirect()->back()->withMessage('Invitation was revoked');
        } catch (Exception $e) {
            return redirect()->back()->withErrors(['Invitation was unable to be revoked']);
        }
    }
}
