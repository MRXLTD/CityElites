<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\BrandApplicationController;
use App\Http\Controllers\BrandOnboardingController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignDiscoveryController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\InfluencerOnboardingController;
use App\Http\Controllers\ThemePreferenceController;

Route::get('/', function () {
    $user = auth()->user();

    /*
     * By the time an authenticated + verified user reaches here,
     * EnsureProfileCompleted has already redirected anyone with an
     * incomplete profile to onboarding — so account_status === 1 always
     * means a fully onboarded influencer or brand.
     */
    if ($user && $user->account_status === 1) {
        if ($user->account_type === 'brand') {
            $user->loadMissing([
                'brandProfile.locations',
                'brandProfile.campaigns.offers',
            ]);

            return view('home.brand');
        }

        $user->loadMissing([
            'influencerProfile.locations.location',
            'influencerProfile.socials',
            'influencerProfile.niches.contentNiche',
        ]);

        return view('home.influencer');
    }

    return view('home.guest');
})->middleware('profile.completed')->name('home');

Route::get('/menu/main', function () {
    $user = auth()->user();

    // Influencer: users.name is the person's own name (consistent across
    // both account types, see CLAUDE.md's "Brand onboarding" entry).
    // Brand: the contact person's name isn't what identifies the account
    // day-to-day, the business is — brand_profiles.business_name.
    // Guests only reach this route directly (the sidebar trigger itself
    // is @auth-only in layouts/app.blade.php), so this is a defensive
    // fallback, not an expected path.
    $sidebarTitle = 'Influencer App';

    if ($user) {
        $sidebarTitle = $user->account_type === 'brand'
            ? ($user->brandProfile?->business_name ?? $user->name)
            : $user->name;
    }

    return view('components.menu-main', [
        'sidebarTitle' => $sidebarTitle,
    ]);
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

        Route::get('/campaigns/discover', [
            CampaignDiscoveryController::class,
            'index',
        ])->name('campaigns.discover');

        Route::get('/campaigns/search', [
            CampaignDiscoveryController::class,
            'search',
        ])->name('campaigns.search');

        Route::get('/campaigns/{campaign}/details', [
            ApplicationController::class,
            'show',
        ])->name('campaigns.details');

        Route::post('/applications', [
            ApplicationController::class,
            'store',
        ])->name('applications.store');

        Route::get('/offers', [
            ApplicationController::class,
            'index',
        ])->name('offers.index');

        Route::get('/brand/campaigns', [
            CampaignController::class,
            'index',
        ])->name('brand.campaigns.index');

        Route::post('/brand/campaigns', [
            CampaignController::class,
            'store',
        ])->name('brand.campaigns.store');

        Route::post('/brand/campaigns/cover-image', [
            CampaignController::class,
            'uploadCoverImage',
        ])->name('brand.campaigns.cover-image.upload');

        Route::get('/brand/campaigns/{campaign}/edit', [
            CampaignController::class,
            'edit',
        ])->name('brand.campaigns.edit');

        Route::put('/brand/campaigns/{campaign}', [
            CampaignController::class,
            'update',
        ])->name('brand.campaigns.update');

        Route::post('/brand/campaigns/{campaign}/toggle-status', [
            CampaignController::class,
            'toggleStatus',
        ])->name('brand.campaigns.toggle-status');

        Route::delete('/brand/campaigns/{campaign}', [
            CampaignController::class,
            'destroy',
        ])->name('brand.campaigns.destroy');

        Route::get('/brand/campaigns/{campaign}/offers', [
            OfferController::class,
            'index',
        ])->name('brand.campaigns.offers.index');

        Route::post('/brand/campaigns/{campaign}/offers', [
            OfferController::class,
            'store',
        ])->name('brand.campaigns.offers.store');

        Route::get('/brand/campaigns/{campaign}/offers/{offer}/edit', [
            OfferController::class,
            'edit',
        ])->name('brand.campaigns.offers.edit');

        Route::put('/brand/campaigns/{campaign}/offers/{offer}', [
            OfferController::class,
            'update',
        ])->name('brand.campaigns.offers.update');

        Route::get('/brand/applications', [
            BrandApplicationController::class,
            'index',
        ])->name('brand.applications.index');

        Route::get('/brand/applications/{application}', [
            BrandApplicationController::class,
            'show',
        ])->name('brand.applications.show');

        Route::patch('/brand/applications/{application}/status', [
            BrandApplicationController::class,
            'updateStatus',
        ])->name('brand.applications.update-status');
    });
});