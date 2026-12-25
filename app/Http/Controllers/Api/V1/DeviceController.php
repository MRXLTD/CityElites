<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class DeviceController extends Controller
{
    /**
     * Take push on this iPhone
     *
     * `token` is the one Apple gave the app, `sandbox` true for a build signed
     * for development. Sent after every start: the token can change. A phone
     * belongs to whoever signed in last, and logging out forgets it.
     */
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64,200}$/'],
            'sandbox' => ['sometimes', 'boolean'],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        $access = $request->user()->currentAccessToken();

        Device::query()->updateOrCreate(['token' => strtolower($data['token'])], [
            'user_id' => $request->user()->id,
            'personal_access_token_id' => $access instanceof PersonalAccessToken ? $access->id : null,
            'platform' => 'ios',
            'sandbox' => (bool) ($data['sandbox'] ?? false),
            'app_version' => $data['app_version'] ?? null,
        ]);

        return response()->noContent();
    }

    /** Stop push on this iPhone */
    public function destroy(Request $request, string $token): Response
    {
        Device::query()->where('user_id', $request->user()->id)->where('token', strtolower($token))->delete();

        return response()->noContent();
    }
}
