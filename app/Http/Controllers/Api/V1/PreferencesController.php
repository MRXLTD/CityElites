<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferencesController extends Controller
{
    /**
     * Update preferences
     *
     * Appearance (auto/light/dark), accent colour and the message chime.
     * Send only the fields that change.
     */
    public function __invoke(Request $request): UserResource
    {
        $data = $request->validate([
            'theme_mode' => ['sometimes', 'string', Rule::in(['auto', 'light', 'dark'])],
            'accent_color' => ['sometimes', 'string', Rule::in(User::ACCENT_COLORS)],
            'notification_sound_enabled' => ['sometimes', 'boolean'],
        ]);

        $request->user()->update($data);

        return new UserResource($request->user()->fresh());
    }
}
