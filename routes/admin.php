<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
 * No profile.completed here — that gate is brand/influencer onboarding
 * specific and doesn't apply to admins, who have no profile row/
 * onboarding flow at all. EnsureAdminConfinement (registered globally in
 * bootstrap/app.php) is what actually restricts these routes to
 * account_type === 'admin' — abort(404) for anyone else, so this area's
 * existence isn't even revealed to a non-admin who guesses the URL.
 */
Route::middleware(['auth', 'email.verified'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');

});
