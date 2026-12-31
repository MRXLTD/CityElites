<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\BrandPlanController;
use App\Http\Controllers\Admin\CancelledCardController;
use App\Http\Controllers\Admin\ChangelogController;
use App\Http\Controllers\Admin\CollaborationController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ErrorController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\InboxController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\MembershipRequestController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PushSubscriptionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SupportTicketController;
use App\Http\Controllers\Admin\TextController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\LogAdminAction;
use Illuminate\Support\Facades\Route;

/*
 * EnsureAdminConfinement (bootstrap/app.php) shows the login at /admin to anybody who is not an admin.
 */
Route::prefix('admin')->name('admin.')->group(function () {
    Route::post('/login', [LoginController::class, 'login'])->name('login');
    Route::post('/login/code', [LoginController::class, 'code'])->middleware('throttle:login-code')->name('login.code');
    Route::post('/login/verify', [LoginController::class, 'verify'])->name('login.verify');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'email.verified', EnsureAdminAccess::class, LogAdminAction::class])->prefix('admin')->name('admin.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index');

    Route::get('/log', [LogController::class, 'index'])->name('log.index');
    Route::get('/changelog', [ChangelogController::class, 'index'])->name('changelog.index');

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
    Route::post('/security/appearance', [SecurityController::class, 'appearance'])->name('security.appearance');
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
    Route::delete('/users/{user:code}/photos/{photo}', [UserController::class, 'destroyPhoto'])->withoutScopedBindings()->name('users.photos.destroy');
    Route::post('/users/{user:code}/photos/{photo}/main', [UserController::class, 'mainPhoto'])->withoutScopedBindings()->name('users.photos.main');
    Route::delete('/users/{user:code}/about', [UserController::class, 'clearAbout'])->name('users.about.destroy');

    Route::get('/locations/search', [UserController::class, 'locationSearch'])->name('locations.search');

    Route::post('/users/{user:code}/brand-locations', [UserController::class, 'storeBrandLocation'])->name('users.brand-locations.store');
    Route::delete('/users/{user:code}/brand-locations/{brandLocation}', [UserController::class, 'destroyBrandLocation'])->name('users.brand-locations.destroy');
    Route::patch('/users/{user:code}/team/{seat}', [UserController::class, 'changeTeamRole'])->withoutScopedBindings()->name('users.team.role');
    Route::post('/users/{user:code}/team/{seat}/owner', [UserController::class, 'handOverBrand'])->withoutScopedBindings()->name('users.team.owner');
    Route::delete('/users/{user:code}/team/{seat}', [UserController::class, 'removeFromTeam'])->withoutScopedBindings()->name('users.team.destroy');
    Route::delete('/users/{user:code}/team-invites/{invite}', [UserController::class, 'withdrawInvite'])->withoutScopedBindings()->name('users.team-invites.destroy');

    Route::post('/users/{user:code}/influencer-locations', [UserController::class, 'storeInfluencerLocation'])->name('users.influencer-locations.store');
    Route::delete('/users/{user:code}/influencer-locations/{influencerLocation}', [UserController::class, 'destroyInfluencerLocation'])->name('users.influencer-locations.destroy');

    Route::post('/users/{user:code}/socials', [UserController::class, 'updateSocials'])->name('users.socials.update');
    Route::post('/users/{user:code}/card', [UserController::class, 'updateCard'])->name('users.card.update');
    Route::post('/users/{user:code}/card-number', [UserController::class, 'updateCardNumber'])->name('users.card-number.update');
    Route::post('/users/{user:code}/creator-status', [UserController::class, 'updateCreatorStatus'])->name('users.status.update');
    Route::post('/users/{user:code}/crawl', [UserController::class, 'crawl'])->middleware('throttle:10,1')->name('users.crawl');
    Route::post('/users/{user:code}/content', [UserController::class, 'updateContent'])->name('users.content.update');

    Route::get('/invitations', [OfferController::class, 'index'])->name('invitations.index');

    Route::get('/invitations/{offer:code}', [OfferController::class, 'edit'])->name('invitations.edit');
    Route::patch('/invitations/{offer:code}', [OfferController::class, 'update'])->name('invitations.update');
    Route::post('/invitations/{offer:code}/toggle-status', [OfferController::class, 'toggleStatus'])->name('invitations.toggle-status');
    Route::delete('/invitations/{offer:code}', [OfferController::class, 'destroy'])->name('invitations.destroy');
    Route::post('/invitations/{offer:code}/slots', [OfferController::class, 'storeSlot'])->name('invitations.slots.store');
    Route::patch('/offer-slots/{slot}', [OfferController::class, 'updateSlot'])->name('offer-slots.update');
    Route::delete('/offer-slots/{slot}', [OfferController::class, 'destroySlot'])->name('offer-slots.destroy');

    Route::get('/membership', [MembershipRequestController::class, 'index'])->name('membership.index');
    Route::get('/membership/{membershipRequest}', [MembershipRequestController::class, 'show'])->name('membership.show');
    Route::get('/membership/{membershipRequest}/proof', [MembershipRequestController::class, 'proof'])->name('membership.proof');
    Route::post('/membership/{membershipRequest}/approve', [MembershipRequestController::class, 'approve'])->name('membership.approve');
    Route::post('/membership/{membershipRequest}/waitlist', [MembershipRequestController::class, 'waitlist'])->name('membership.waitlist');
    Route::post('/membership/{membershipRequest}/decline', [MembershipRequestController::class, 'decline'])->name('membership.decline');
    Route::post('/membership/{membershipRequest}/resend', [MembershipRequestController::class, 'resend'])->name('membership.resend');

    Route::post('/membership/{membershipRequest}/crawl', [MembershipRequestController::class, 'crawl'])->middleware('throttle:10,1')->name('membership.crawl');
    Route::post('/membership/{membershipRequest}/reopen', [MembershipRequestController::class, 'reopen'])->name('membership.reopen');
    Route::post('/membership/{membershipRequest}/note', [MembershipRequestController::class, 'note'])->name('membership.note');
    Route::delete('/membership/{membershipRequest}', [MembershipRequestController::class, 'destroy'])->name('membership.destroy');

    Route::get('/search', SearchController::class)->name('search');

    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::get('/subscriptions/{user:code}', [SubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::post('/subscriptions/{user:code}/plan', [SubscriptionController::class, 'change'])->name('subscriptions.change');
    Route::post('/subscriptions/{user:code}/discount', [SubscriptionController::class, 'discount'])->name('subscriptions.discount');
    Route::post('/subscriptions/{user:code}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
    Route::post('/subscriptions/{user:code}/resume', [SubscriptionController::class, 'resume'])->name('subscriptions.resume');
    Route::post('/subscriptions/{user:code}/read', [SubscriptionController::class, 'read'])->name('subscriptions.read');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments/{invoice}/refund', [PaymentController::class, 'refund'])->name('payments.refund');
    Route::post('/payments/{invoice}/retry', [PaymentController::class, 'retry'])->name('payments.retry');
    Route::post('/payments/{invoice}/void', [PaymentController::class, 'void'])->name('payments.void');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/discounts', [PlanController::class, 'discounts'])->name('plans.discounts');
    Route::get('/plans/free-months', [PlanController::class, 'free'])->name('plans.free');
    Route::get('/plans/stripe', [PlanController::class, 'stripe'])->name('plans.stripe');
    Route::post('/plans', [PlanController::class, 'update'])->name('plans.update');
    Route::post('/plans/new', [PlanController::class, 'store'])->name('plans.store');
    Route::post('/plans/free-months', [PlanController::class, 'options'])->name('plans.options');
    Route::post('/plans/stripe', [PlanController::class, 'connect'])->middleware('throttle:10,1')->name('plans.connect');
    Route::post('/plans/discounts', [DiscountController::class, 'store'])->name('plans.discounts.store');
    Route::delete('/plans/discounts/{discount}', [DiscountController::class, 'end'])->name('plans.discounts.end');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    Route::post('/users/{user:code}/plan', [BrandPlanController::class, 'give'])->name('users.plan.give');
    Route::delete('/users/{user:code}/plan/{grant}', [BrandPlanController::class, 'end'])->withoutScopedBindings()->name('users.plan.end');
    Route::delete('/users/{user:code}/subscription', [BrandPlanController::class, 'endSubscription'])->name('users.subscription.end');

    Route::get('/cancelled-cards', [CancelledCardController::class, 'index'])->name('cancelled.index');
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::post('/announcements/{announcement}/stop', [AnnouncementController::class, 'stop'])->name('announcements.stop');
    Route::get('/health', [HealthController::class, 'index'])->name('health.index');
    Route::post('/health/email', [HealthController::class, 'email'])->name('health.email');
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    // One inbox since 0.16.0; bookmarks and older emails still lead there.
    Route::redirect('/support', '/admin/inbox?from=member');
    Route::redirect('/messages', '/admin/inbox?from=website');
    Route::get('/support/{ticket:code}', [SupportTicketController::class, 'show'])->name('support.show');
    Route::post('/support/{ticket:code}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
    Route::post('/support/{ticket:code}/close', [SupportTicketController::class, 'close'])->name('support.close');
    Route::get('/support-messages/{message}/attachment', [SupportTicketController::class, 'attachment'])->name('support.attachment');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::post('/reports/{report}/dismiss', [ReportController::class, 'dismiss'])->name('reports.dismiss');
    Route::post('/reports/{report}/warn', [ReportController::class, 'warn'])->name('reports.warn');
    Route::post('/reports/{report}/remove', [ReportController::class, 'remove'])->name('reports.remove');
    Route::post('/reports/{report}/suspend', [ReportController::class, 'suspend'])->name('reports.suspend');
    Route::get('/texts', [TextController::class, 'index'])->name('texts.index');
    Route::post('/texts', [TextController::class, 'publish'])->name('texts.publish');
    Route::get('/texts/all', [TextController::class, 'page'])->name('texts.search');
    Route::get('/texts/of/{part}/{group}', [TextController::class, 'page'])->name('texts.page');
    Route::post('/texts/languages', [TextController::class, 'addLanguage'])->name('texts.languages.store');
    Route::post('/texts/languages/{code}', [TextController::class, 'updateLanguage'])->name('texts.languages.update');
    Route::delete('/texts/languages/{code}', [TextController::class, 'removeLanguage'])->name('texts.languages.destroy');
    Route::get('/texts/languages/{code}/export', [TextController::class, 'export'])->name('texts.export');
    Route::post('/texts/languages/{code}/import', [TextController::class, 'import'])->name('texts.import');
    Route::post('/texts/translate', [TextController::class, 'translate'])->middleware('throttle:translate')->name('texts.translate');
    Route::get('/texts/pictures/{view}/{name}', [TextController::class, 'picture'])->where(['view' => '[a-z]+', 'name' => '[A-Za-z0-9 ._-]+'])->name('texts.picture');
    Route::get('/texts/emails/{name}', [TextController::class, 'email'])->name('texts.email');
    Route::post('/texts/emails/{name}', [TextController::class, 'sendEmail'])->name('texts.email.send');
    Route::get('/texts/{page}', [TextController::class, 'edit'])->name('texts.edit');
    Route::post('/texts/{page}', [TextController::class, 'update'])->name('texts.update');
    Route::get('/messages/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact.show');
    Route::post('/messages/{contactMessage}/reply', [ContactMessageController::class, 'reply'])->name('contact.reply');
    Route::post('/messages/{contactMessage}/done', [ContactMessageController::class, 'done'])->name('contact.done');
    Route::delete('/messages/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('contact.destroy');

    Route::get('/collaborations', [CollaborationController::class, 'index'])->name('collaborations.index');
    Route::get('/collaborations/{collaboration:code}', [CollaborationController::class, 'show'])->name('collaborations.show');
    Route::get('/collaborations/{collaboration:code}/pictures/{picture}', [CollaborationController::class, 'picture'])->whereNumber('picture')->name('collaborations.picture');
    Route::delete('/collab-messages/{message}', [CollaborationController::class, 'removeMessage'])->name('collab-messages.remove');
    Route::post('/collaborations/{collaboration:code}/cancel', [CollaborationController::class, 'cancel'])->name('collaborations.cancel');
    Route::post('/collaborations/{collaboration:code}/move', [CollaborationController::class, 'move'])->name('collaborations.move');
    Route::post('/collaborations/{collaboration:code}/attended', [CollaborationController::class, 'attended'])->name('collaborations.attended');
    Route::post('/collaborations/{collaboration:code}/no-show', [CollaborationController::class, 'noShow'])->name('collaborations.no-show');
    Route::post('/collaborations/{collaboration:code}/confirm', [CollaborationController::class, 'confirm'])->name('collaborations.confirm');
    Route::post('/collaborations/{collaboration:code}/rate', [CollaborationController::class, 'rate'])->name('collaborations.rate');
    Route::post('/collaborations/{collaboration:code}/complete', [CollaborationController::class, 'complete'])->name('collaborations.complete');
    Route::get('/collab-messages/{message}/attachment', [CollaborationController::class, 'attachment'])->name('collab-messages.attachment');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/closed', [SettingsController::class, 'closed'])->name('settings.closed');
    Route::post('/settings/restore', [SettingsController::class, 'restore'])->name('settings.restore');

});
