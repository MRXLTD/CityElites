<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ThemePreferenceController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'theme_mode' => ['required', 'string', 'in:auto,light,dark'],
            'accent_color' => [
                'required',
                'string',
                'in:blue,purple,pink,red,orange,yellow,green,teal,indigo,gray',
            ],
        ]);

        $request->user()->update($validated);

        return response()->json(['success' => true]);
    }
}
