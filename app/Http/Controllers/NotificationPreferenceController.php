<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Same "instant-save on toggle, no separate Save button" convention as
 * ThemePreferenceController — each of the two iOS toggles in Account
 * Settings' Preferences section posts its own new value the moment it's
 * flipped. Independently toggleable per explicit request (in-app
 * banners and sound can be in any combination), so this accepts either
 * field alone rather than requiring both every time.
 */
class NotificationPreferenceController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'notifications_enabled' => ['sometimes', 'boolean'],
            'notification_sound_enabled' => ['sometimes', 'boolean'],
        ]);

        $request->user()->update($validated);

        return response()->json(['success' => true]);
    }
}
