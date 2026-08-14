<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ProfileController extends Controller
{
    public function complete(): View
    {
        return view('profile.complete');
    }
}