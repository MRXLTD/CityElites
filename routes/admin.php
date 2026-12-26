<?php

use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ErrorController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\PushSubscriptionController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\LogAdminAction;
use Illuminate\Support\Facades\Route;

/*
 * No profile.completed here — that gate is brand/influencer onboarding
 * specific and doesn't apply to admins, who have no profile row/
 * onboarding flow at all. EnsureAdminConfinement (registered globally in
 * bootstrap/app.php) is what actually restricts these routes to
 * account_type === 'admin' — abort(404) for anyone else, so this area's
 * existence isn't even revealed to a non-admin who guesses the URL.
 */
Route::middleware(['auth', 'email.verified', EnsureAdminAccess::class, LogAdminAction::class])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/statistics', [\App\Http\Controllers\Admin\StatisticsController::class, 'index'])->name('statistics.index');

    Route::get('/log', [LogController::class, 'index'])->name('log.index');

    Route::get('/errors', [ErrorController::class, 'index'])->name('errors.index');
    Route::get('/errors/{report}', [ErrorController::class, 'show'])->whereNumber('report')->name('errors.show');
    Route::post('/errors/{report}/settle', [ErrorController::class, 'resolve'])->whereNumber('report')->name('errors.resolve');
    Route::delete('/errors/{report}', [ErrorController::class, 'destroy'])->whereNumber('report')->name('errors.destroy');

    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::post('/security/enable', [SecurityController::class, 'enable'])->name('security.enable');
    Route::post('/security/confirm', [SecurityController::class, 'confirm'])->name('security.confirm');
    Route::post('/security/codes', [SecurityController::class, 'codes'])->name('security.codes');
    Route::post('/security/disable', [SecurityController::class, 'disable'])->name('security.disable');
    Route::post('/security/email', [SecurityController::class, 'email'])->middleware('throttle:5,1')->name('security.email');
    Route::post('/security/email/confirm', [SecurityController::class, 'confirmEmail'])->middleware('throttle:10,1')->name('security.email.confirm');
    Route::post('/security/email/cancel', [SecurityController::class, 'cancelEmail'])->name('security.email.cancel');
    Route::post('/security/password', [SecurityController::class, 'password'])->middleware('throttle:10,1')->name('security.password');
    Route::post('/security/emails', [SecurityController::class, 'emails'])->name('security.emails');
    Route::get('/two-factor', [SecurityController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [SecurityController::class, 'verify'])->name('two-factor.verify');
    Route::post('/users/{user:code}/role', [UserController::class, 'updateRole'])->name('users.role');
    Route::post('/users/{user:code}/two-factor/reset', [SecurityController::class, 'reset'])->name('users.two-factor.reset');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user:code}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user:code}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user:code}/status', [UserController::class, 'updateStatus'])->name('users.status');
    Route::post('/users/{user:code}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
    Route::post('/users/{user:code}/push/test', [PushSubscriptionController::class, 'test'])->name('users.push.test');
    Route::delete('/users/{user:code}/push/{pushSubscription}', [PushSubscriptionController::class, 'destroy'])->name('users.push.destroy');
    Route::delete('/users/{user:code}/devices/{device}', [PushSubscriptionController::class, 'destroyPhone'])->name('users.devices.destroy');
    Route::delete('/users/{user:code}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');

    Route::post('/users/{user:code}/avatar', [UserController::class, 'uploadAvatar'])->name('users.avatar');

    Route::get('/locations/search', [UserController::class, 'locationSearch'])->name('locations.search');

    Route::post('/users/{user:code}/brand-locations', [UserController::class, 'storeBrandLocation'])->name('users.brand-locations.store');
    Route::delete('/users/{user:code}/brand-locations/{brandLocation}', [UserController::class, 'destroyBrandLocation'])->name('users.brand-locations.destroy');
    Route::delete('/users/{user:code}/team/{seat}', [UserController::class, 'removeFromTeam'])->withoutScopedBindings()->name('users.team.destroy');
    Route::delete('/users/{user:code}/team-invites/{invite}', [UserController::class, 'withdrawInvite'])->withoutScopedBindings()->name('users.team-invites.destroy');

    Route::post('/users/{user:code}/influencer-locations', [UserController::class, 'storeInfluencerLocation'])->name('users.influencer-locations.store');
    Route::delete('/users/{user:code}/influencer-locations/{influencerLocation}', [UserController::class, 'destroyInfluencerLocation'])->name('users.influencer-locations.destroy');

    Route::post('/users/{user:code}/socials', [UserController::class, 'updateSocials'])->name('users.socials.update');
    Route::post('/users/{user:code}/socials/{platform}/proven', [UserController::class, 'proveSocial'])->name('users.socials.proven');
    Route::post('/users/{user:code}/card', [UserController::class, 'updateCard'])->name('users.card.update');
    Route::post('/users/{user:code}/creator-status', [UserController::class, 'updateCreatorStatus'])->name('users.status.update');
    Route::post('/users/{user:code}/crawl', [UserController::class, 'crawl'])->middleware('throttle:10,1')->name('users.crawl');
    Route::post('/users/{user:code}/content', [UserController::class, 'updateContent'])->name('users.content.update');

    Route::get('/invitations', [OfferController::class, 'index'])->name('invitations.index');

    Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/{campaign}/edit', [CampaignController::class, 'edit'])->name('campaigns.edit');
    Route::patch('/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
    Route::post('/campaigns/{campaign}/toggle-status', [CampaignController::class, 'toggleStatus'])->name('campaigns.toggle-status');
    Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');

    Route::get('/campaigns/{campaign}/offers/{offer:code}/edit', [OfferController::class, 'edit'])->name('campaigns.offers.edit');
    Route::patch('/campaigns/{campaign}/offers/{offer:code}', [OfferController::class, 'update'])->name('campaigns.offers.update');
    Route::delete('/campaigns/{campaign}/offers/{offer:code}', [OfferController::class, 'destroy'])->name('campaigns.offers.destroy');
    Route::post('/campaigns/{campaign}/offers/{offer:code}/slots', [OfferController::class, 'storeSlot'])->name('campaigns.offers.slots.store');
    Route::patch('/offer-slots/{slot}', [OfferController::class, 'updateSlot'])->name('offer-slots.update');
    Route::delete('/offer-slots/{slot}', [OfferController::class, 'destroySlot'])->name('offer-slots.destroy');

    Route::get('/membership', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'index'])->name('membership.index');
    Route::get('/membership/{membershipRequest}', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'show'])->name('membership.show');
    Route::get('/membership/{membershipRequest}/proof', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'proof'])->name('membership.proof');
    Route::post('/membership/{membershipRequest}/approve', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'approve'])->name('membership.approve');
    Route::post('/membership/{membershipRequest}/waitlist', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'waitlist'])->name('membership.waitlist');
    Route::post('/membership/{membershipRequest}/decline', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'decline'])->name('membership.decline');
    Route::post('/membership/{membershipRequest}/resend', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'resend'])->name('membership.resend');

    Route::post('/membership/{membershipRequest}/crawl', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'crawl'])->middleware('throttle:10,1')->name('membership.crawl');
    Route::post('/membership/{membershipRequest}/reopen', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'reopen'])->name('membership.reopen');
    Route::post('/membership/{membershipRequest}/note', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'note'])->name('membership.note');
    Route::delete('/membership/{membershipRequest}', [\App\Http\Controllers\Admin\MembershipRequestController::class, 'destroy'])->name('membership.destroy');

    Route::get('/brand-levels', [\App\Http\Controllers\Admin\BrandLevelController::class, 'index'])->name('brand-levels.index');
    Route::post('/brand-levels', [\App\Http\Controllers\Admin\BrandLevelController::class, 'update'])->name('brand-levels.update');
    Route::post('/brand-levels/new', [\App\Http\Controllers\Admin\BrandLevelController::class, 'store'])->name('brand-levels.store');
    Route::delete('/brand-levels/{brandLevel}', [\App\Http\Controllers\Admin\BrandLevelController::class, 'destroy'])->name('brand-levels.destroy');

    Route::get('/plans', [\App\Http\Controllers\Admin\PlanController::class, 'index'])->name('plans.index');
    Route::post('/plans', [\App\Http\Controllers\Admin\PlanController::class, 'update'])->name('plans.update');
    Route::post('/plans/new', [\App\Http\Controllers\Admin\PlanController::class, 'store'])->name('plans.store');
    Route::post('/plans/free-months', [\App\Http\Controllers\Admin\PlanController::class, 'options'])->name('plans.options');
    Route::post('/plans/stripe', [\App\Http\Controllers\Admin\PlanController::class, 'connect'])->middleware('throttle:10,1')->name('plans.connect');
    Route::delete('/plans/{plan}', [\App\Http\Controllers\Admin\PlanController::class, 'destroy'])->name('plans.destroy');
    Route::post('/users/{user:code}/plan', [\App\Http\Controllers\Admin\BrandPlanController::class, 'give'])->name('users.plan.give');
    Route::delete('/users/{user:code}/plan/{grant}', [\App\Http\Controllers\Admin\BrandPlanController::class, 'end'])->withoutScopedBindings()->name('users.plan.end');
    Route::delete('/users/{user:code}/subscription', [\App\Http\Controllers\Admin\BrandPlanController::class, 'endSubscription'])->name('users.subscription.end');

    Route::get('/cancelled-cards', [\App\Http\Controllers\Admin\CancelledCardController::class, 'index'])->name('cancelled.index');
    Route::get('/support', [\App\Http\Controllers\Admin\SupportTicketController::class, 'index'])->name('support.index');
    Route::get('/support/{ticket:code}', [\App\Http\Controllers\Admin\SupportTicketController::class, 'show'])->name('support.show');
    Route::post('/support/{ticket:code}/reply', [\App\Http\Controllers\Admin\SupportTicketController::class, 'reply'])->name('support.reply');
    Route::post('/support/{ticket:code}/close', [\App\Http\Controllers\Admin\SupportTicketController::class, 'close'])->name('support.close');
    Route::get('/support-messages/{message}/attachment', [\App\Http\Controllers\Admin\SupportTicketController::class, 'attachment'])->name('support.attachment');
    Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [\App\Http\Controllers\Admin\ReportController::class, 'show'])->name('reports.show');
    Route::post('/reports/{report}/dismiss', [\App\Http\Controllers\Admin\ReportController::class, 'dismiss'])->name('reports.dismiss');
    Route::post('/reports/{report}/warn', [\App\Http\Controllers\Admin\ReportController::class, 'warn'])->name('reports.warn');
    Route::post('/reports/{report}/remove', [\App\Http\Controllers\Admin\ReportController::class, 'remove'])->name('reports.remove');
    Route::post('/reports/{report}/suspend', [\App\Http\Controllers\Admin\ReportController::class, 'suspend'])->name('reports.suspend');
    Route::get('/texts', [\App\Http\Controllers\Admin\TextController::class, 'index'])->name('texts.index');
    Route::get('/texts/{page}', [\App\Http\Controllers\Admin\TextController::class, 'edit'])->name('texts.edit');
    Route::post('/texts/{page}', [\App\Http\Controllers\Admin\TextController::class, 'update'])->name('texts.update');
    Route::get('/messages', [\App\Http\Controllers\Admin\ContactMessageController::class, 'index'])->name('contact.index');
    Route::get('/messages/{contactMessage}', [\App\Http\Controllers\Admin\ContactMessageController::class, 'show'])->name('contact.show');
    Route::post('/messages/{contactMessage}/reply', [\App\Http\Controllers\Admin\ContactMessageController::class, 'reply'])->name('contact.reply');
    Route::post('/messages/{contactMessage}/unread', [\App\Http\Controllers\Admin\ContactMessageController::class, 'unread'])->name('contact.unread');
    Route::delete('/messages/{contactMessage}', [\App\Http\Controllers\Admin\ContactMessageController::class, 'destroy'])->name('contact.destroy');

    Route::get('/collaborations', [\App\Http\Controllers\Admin\CollaborationController::class, 'index'])->name('collaborations.index');
    Route::get('/collaborations/{collaboration:code}', [\App\Http\Controllers\Admin\CollaborationController::class, 'show'])->name('collaborations.show');
    Route::get('/collaborations/{collaboration:code}/pictures/{picture}', [\App\Http\Controllers\Admin\CollaborationController::class, 'picture'])->whereNumber('picture')->name('collaborations.picture');
    Route::delete('/collab-messages/{message}', [\App\Http\Controllers\Admin\CollaborationController::class, 'removeMessage'])->name('collab-messages.remove');
    Route::post('/collaborations/{collaboration:code}/cancel', [\App\Http\Controllers\Admin\CollaborationController::class, 'cancel'])->name('collaborations.cancel');
    Route::post('/collaborations/{collaboration:code}/move', [\App\Http\Controllers\Admin\CollaborationController::class, 'move'])->name('collaborations.move');
    Route::post('/collaborations/{collaboration:code}/attended', [\App\Http\Controllers\Admin\CollaborationController::class, 'attended'])->name('collaborations.attended');
    Route::post('/collaborations/{collaboration:code}/no-show', [\App\Http\Controllers\Admin\CollaborationController::class, 'noShow'])->name('collaborations.no-show');
    Route::post('/collaborations/{collaboration:code}/confirm', [\App\Http\Controllers\Admin\CollaborationController::class, 'confirm'])->name('collaborations.confirm');
    Route::post('/collaborations/{collaboration:code}/rate', [\App\Http\Controllers\Admin\CollaborationController::class, 'rate'])->name('collaborations.rate');
    Route::post('/collaborations/{collaboration:code}/complete', [\App\Http\Controllers\Admin\CollaborationController::class, 'complete'])->name('collaborations.complete');
    Route::get('/collab-messages/{message}/attachment', [\App\Http\Controllers\Admin\CollaborationController::class, 'attachment'])->name('collab-messages.attachment');

    // The retired app's records (kept in the code for the sandbox and the tests).
    Route::middleware('legacy.ui')->group(function () {
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::get('/applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
    Route::post('/applications/{application}/status', [ApplicationController::class, 'updateStatus'])->name('applications.status');
    Route::post('/applications/{application}/visit', [ApplicationController::class, 'updateVisit'])->name('applications.visit');
    Route::delete('/applications/{application}', [ApplicationController::class, 'destroy'])->name('applications.destroy');
    });

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/restore', [SettingsController::class, 'restore'])->name('settings.restore');

});
