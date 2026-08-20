<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /app-settings — theme (appearance mode, quick Dark Mode toggle, accent
 * color) and notification preferences, split out from Account Settings
 * (which stays profile/identity data: name, business details, socials,
 * cities, email, danger zone). Both this page and Account Settings share
 * the sidebar's "Settings" section. The actual save endpoints are
 * unchanged — ThemePreferenceController/NotificationPreferenceController
 * — only WHERE their controls are shown moved.
 */
class AppSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.app-settings', [
            'user' => $request->user(),
        ]);
    }
}
