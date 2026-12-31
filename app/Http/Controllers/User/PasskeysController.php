<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PasskeysController extends Controller
{
    public function __construct(public PasskeyService $service) {}

    public function index(Request $request): View
    {
        return view('user.passkeys')->with([
            'passkeys' => $request->user()->passkeys()
                ->select('id', 'name', 'last_used_at', 'created_at')
                ->latest('id')
                ->get(),
        ]);
    }

    /**
     * Start adding a passkey: the options the browser creates it with.
     */
    public function options(Request $request): Response
    {
        return response($this->service->registerOptions($request->user()), headers: ['Content-Type' => 'application/json']);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'passkey' => ['required', 'string', 'json', 'max:20000'],
        ]);

        $passkey = $this->service->register($request->user(), $validated['name'], $validated['passkey']);

        $request->session()->flash('message', 'Passkey added');

        return response()->json(['data' => ['id' => $passkey->id, 'name' => $passkey->name]], 201);
    }

    public function destroy(Request $request, int $passkey): RedirectResponse
    {
        $this->service->delete($request->user(), $passkey);

        return redirect()->route('user.security.passkeys')->withMessage('Passkey deleted');
    }
}
