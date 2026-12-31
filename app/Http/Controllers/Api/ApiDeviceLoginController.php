<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DeviceLoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiDeviceLoginController extends Controller
{
    public function __construct(public DeviceLoginService $service) {}

    /**
     * Device Login
     *
     * Create a new device token for the user. A user with two factor turned on
     * gets a 202 with a `challenge` instead; send it to `device-login/verify`
     * with their code to get the token.
     *
     * @return JsonResponse
     */
    public function create(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:255',
        ]);

        $result = $this->service->login($data['email'], $data['password'], $data['device_name']);

        return response()->json(['data' => $result], isset($result['token']) ? 200 : 202);
    }

    /**
     * Device Login: Two Factor
     *
     * Exchange a device login challenge and the user's two factor code (emailed,
     * or from their authenticator app) for a device token.
     *
     * @return JsonResponse
     */
    public function verify(Request $request)
    {
        $data = $request->validate([
            'challenge' => 'required|string|max:255',
            'one_time_password' => 'required|string|max:20',
        ]);

        return response()->json([
            'data' => [
                'token' => $this->service->verify($data['challenge'], $data['one_time_password']),
            ],
        ]);
    }
}
