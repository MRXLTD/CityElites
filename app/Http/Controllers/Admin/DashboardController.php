<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * /admin's own landing page — just redirects to Users for this first
 * pass (the only real admin functionality that exists yet). A real
 * dashboard (platform stats, etc.) is a future round, not part of the
 * current "user management" slice.
 */
class DashboardController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('admin.users.index');
    }
}
