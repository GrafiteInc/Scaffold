<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsActive;
use App\Services\PasskeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Log in with a passkey instead of a password. Two factor still applies
 * afterwards, through the `two-factor` middleware.
 */
class PasskeyLoginController extends Controller
{
    public function __construct(public PasskeyService $service) {}

    public function options(): Response
    {
        return response($this->service->loginOptions(), headers: ['Content-Type' => 'application/json']);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['passkey' => ['required', 'string', 'json', 'max:10000']]);

        $user = $this->service->userFor($request->input('passkey'));

        if (! $user) {
            throw ValidationException::withMessages(['passkey' => 'That passkey could not be used to log in.']);
        }

        if ($user->isDisabled()) {
            throw ValidationException::withMessages(['passkey' => EnsureUserIsActive::MESSAGE]);
        }

        auth()->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        activity('login');
        $user->deviceLogin();

        return redirect()->intended(route('dashboard'));
    }
}
