<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Same "instant-save on toggle, no separate Save button" convention as
 * ThemePreferenceController — the chat-chime toggle in App Settings
 * posts its new value the moment it's flipped. The banner-notifications
 * counterpart (notifications_enabled) was built and then scrapped by
 * explicit request, along with the banner UI itself — this only ever
 * controls the chat chime now.
 */
class NotificationPreferenceController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'notification_sound_enabled' => ['required', 'boolean'],
        ]);

        $request->user()->update($validated);

        return response()->json(['success' => true]);
    }
}
