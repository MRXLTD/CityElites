<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BrandOnboardingController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\InfluencerOnboardingController;
use App\Http\Controllers\ThemePreferenceController;

Route::get('/', function () {
    return view('home');
})->middleware('profile.completed')->name('home');

Route::get('/menu/main', function () {
    return view('components.menu-main');
})->name('menu.main');

Route::get('/menu/colors', function () {
    return view('components.menu-colors');
})->name('menu.colors');

Route::middleware('auth')->group(function () {

    Route::post('/verification/verify', [
        EmailVerificationController::class,
        'verify',
    ])->name('verification.verify');

    Route::post('/verification/resend', [
        EmailVerificationController::class,
        'resend',
    ])->name('verification.resend');

    Route::post('/influencer/onboarding/about-you', [
        InfluencerOnboardingController::class,
        'updateAboutYou',
    ])->name('influencer.onboarding.about-you');

    Route::get('/locations/search', [
        LocationController::class,
        'search',
    ])->name('locations.search');

    Route::post('/preferences/theme', [
        ThemePreferenceController::class,
        'update',
    ])->name('preferences.theme');

    Route::middleware('profile.completed')->group(function () {

        Route::get('/profile/complete', [
            ProfileController::class,
            'complete',
        ])->name('profile.complete');

        Route::get('/influencer/onboarding/socials', [
            InfluencerOnboardingController::class,
            'socials',
        ])->name('influencer.onboarding.socials');

        Route::post('/influencer/onboarding/socials', [
            InfluencerOnboardingController::class,
            'updateSocials',
        ])->name('influencer.onboarding.socials.update');

        Route::get('/influencer/onboarding/content', [
            InfluencerOnboardingController::class,
            'content',
        ])->name('influencer.onboarding.content');

        Route::post('/influencer/onboarding/content', [
            InfluencerOnboardingController::class,
            'updateContent',
        ])->name('influencer.onboarding.content.update');

        Route::get('/brand/onboarding/location', [
            BrandOnboardingController::class,
            'location',
        ])->name('brand.onboarding.location');

        Route::get('/brand/onboarding/location/search', [
            BrandOnboardingController::class,
            'searchLocation',
        ])->name('brand.onboarding.location.search');

        Route::post('/brand/onboarding/location', [
            BrandOnboardingController::class,
            'updateLocation',
        ])->name('brand.onboarding.location.update');
    });
});