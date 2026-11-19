<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ThemePreferenceController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'theme_mode' => ['required', 'string', 'in:auto,light,dark'],
            'accent_color' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Models\User::ACCENT_COLORS)],
        ]);

        $request->user()->update($validated);

        return response()->json(['success' => true]);
    }
}
