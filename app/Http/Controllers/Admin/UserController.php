<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUserDisableRequest;
use App\Http\Requests\AdminUserUpdateRequest;
use App\Models\Invite;
use App\Models\User;
use App\Services\InviteService;
use App\Services\TwoFactorService;
use App\Services\UserService;
use App\View\Forms\AdminUserForm;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index()
    {
        $invites = Invite::where([
            'model_id' => null,
        ])->get();

        $index = app(AdminUserForm::class)->index();

        return view('admin.users.index')
            ->with(compact('index', 'invites'));
    }

    /**
     * Search for a matching User.
     *
     * @return View
     */
    public function search(Request $request)
    {
        $query = app(User::class)->search($request->search);

        $index = app(AdminUserForm::class)->index($query);

        $invites = Invite::where([
            'model_id' => null,
        ])->get();

        return view('admin.users.index')
            ->with(compact('index', 'invites'));
    }

    /**
     * Show the form for inviting a User.
     *
     * @return View
     */
    public function getInvite()
    {
        return view('admin.users.invite');
    }

    /**
     * Show the form for inviting a customer.
     *
     * @return RedirectResponse
     */
    public function postInvite(Request $request)
    {
        try {
            app(InviteService::class)->inviteToApp($request->email, $request->user());

            return redirect()->back()->with('message', 'Invitation was sent');
        } catch (Throwable $th) {
            return redirect()->back()->withErrors(['Invitation was not sent']);
        }
    }

    /**
     * Switch to a different User.
     *
     * @return RedirectResponse
     */
    public function switchToUser(Request $request, User $user)
    {
        if ($user->isDisabled()) {
            return redirect()->back()->withErrors(['This user is disabled.']);
        }

        $request->session()->put('original_user', auth()->id());

        Auth::login($user);

        // The admin passed their own two factor to reach this route.
        app(TwoFactorService::class)->markVerified($request, $user);

        return redirect()->route('home')->withMessage('You switched users!');
    }

    /**
     * Switch back to your original user.
     *
     * @return RedirectResponse
     */
    public function switchBack(Request $request)
    {
        if (! session('original_user')) {
            abort(401);
        }

        $user = User::find(session('original_user'));

        $request->session()->forget('original_user');

        abort_unless($user, 401);

        Auth::login($user);

        app(TwoFactorService::class)->markVerified($request, $user);

        return redirect()->route('home')->withMessage('You switched back!');
    }

    /**
     * Create a user
     *
     *
     * @return RedirectResponse
     */
    public function store(Request $request)
    {
        try {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make(Str::random()),
                'timezone' => $request->timezone,
                'country' => $request->country,
            ]);

            // Assign the user to the role, then clear the roles cache
            $user->roles()->sync($request->role)->refreshCache();

            return redirect()->back()->with('message', 'Successfully created, but will need to reset password.');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->with('errors', ['Failed to create']);
        }
    }

    /**
     * Show the form for editing the User.
     *
     * @return View
     */
    public function edit(User $user)
    {
        $activities = $user->activities()->orderBy('created_at', 'DESC')
            ->limit(25)->get();

        return view('admin.users.edit')
            ->with(compact('activities', 'user'));
    }

    /**
     * Update the User in storage.
     *
     * @return RedirectResponse
     */
    public function update(AdminUserUpdateRequest $request, User $user)
    {
        try {
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
            ]);

            $user->roles()->sync($request->role);

            return redirect()->back()->with('message', 'Successfully updated');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->with('errors', ['Failed to update']);
        }
    }

    /**
     * Remove the User from storage.
     *
     * @return RedirectResponse
     */
    public function destroy(User $user)
    {
        $user->delete();

        return redirect()->route('admin.users.index');
    }

    /**
     * Disable the User's access, permanently or until a given time.
     *
     * @return RedirectResponse
     */
    public function disable(AdminUserDisableRequest $request, User $user, UserService $service)
    {
        abort_if($user->is($request->user()), 422, 'You cannot disable your own account.');

        try {
            $until = $request->filled('until') ? Carbon::parse($request->until) : null;

            $service->disable($user, $request->reason, $until, $request->user());

            return redirect()->back()->with('message', 'User disabled');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->withErrors(['Failed to disable user']);
        }
    }

    /**
     * Restore the User's access.
     *
     * @return RedirectResponse
     */
    public function enable(Request $request, User $user, UserService $service)
    {
        try {
            $service->enable($user, $request->user());

            return redirect()->back()->with('message', 'User enabled');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->withErrors(['Failed to enable user']);
        }
    }

    /**
     * Make the User change their password on their next request.
     *
     * @return RedirectResponse
     */
    public function requirePasswordReset(Request $request, User $user, UserService $service)
    {
        abort_if($user->is($request->user()), 422, 'Change your own password from your Security settings.');

        try {
            $service->requirePasswordReset($user, $request->user());

            return redirect()->back()->with('message', 'User must change their password');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->withErrors(['Failed to require a password reset']);
        }
    }

    /**
     * Withdraw the User's password reset requirement.
     *
     * @return RedirectResponse
     */
    public function clearPasswordReset(Request $request, User $user, UserService $service)
    {
        try {
            $service->clearPasswordReset($user, $request->user());

            return redirect()->back()->with('message', 'Password reset requirement cleared');
        } catch (Exception $e) {
            Log::error($e);

            return redirect()->back()->withErrors(['Failed to clear the password reset requirement']);
        }
    }
}
