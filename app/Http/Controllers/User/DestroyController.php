<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Notifications\StandardEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

class DestroyController extends Controller
{
    /**
     * Destroy a user account.
     *
     * @return RedirectResponse
     */
    public function destroy(Request $request)
    {
        $user = $request->user();

        if ($user->avatar) {
            Storage::delete($user->avatar);
        }

        $subject = 'Account Deletion.';
        $message = 'Your account has been deleted.';

        Notification::route('mail', $user->email)
            ->notify(new StandardEmail($user->name, $subject, $message));

        // Log out first: logout cycles the remember token with save(), which
        // would re-insert an already deleted user.
        Auth::logout();

        $user->delete();

        return redirect()->route('home')->withMessage('Your account was deleted');
    }
}
