<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AppNotification;
use App\Models\Conversation;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin-side applications oversight — read-mostly across every brand's
 * applications, plus a support-driven status override and delete for
 * spam/cleanup. Application::displayStatus() is the shared
 * derived-status logic; index() mirrors it as SQL so filtering can
 * paginate at the DB level.
 */
class ApplicationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $validStatuses = ['all', ...Application::DISPLAY_STATUSES];
        $status = $request->query('status', 'all');
        $status = in_array($status, $validStatuses, true) ? $status : 'all';

        $search = trim((string) $request->query('q', ''));

        // Status is derived (see displayStatus()) rather than a stored
        // column, but every derivation is expressible as a real WHERE/
        // whereHas condition — filtering here, before pagination, is what
        // lets this run as a real DB-level paginate() instead of pulling
        // every row in the table into memory on every page load.
        $applications = Application::query()
            ->with(['influencerProfile.user', 'campaign.brandProfile', 'offer', 'visit'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->whereHas('influencerProfile.user', fn ($q) => $q->where('name', 'ilike', $like))
                        ->orWhereHas('campaign', fn ($q) => $q->where('name', 'ilike', $like))
                        ->orWhereHas('campaign.brandProfile', fn ($q) => $q->where('business_name', 'ilike', $like));
                });
            })
            ->when($status !== 'all', function ($query) use ($status) {
                if ($status === 'rejected') {
                    $query->where('status', 'rejected');
                } elseif ($status === 'pending') {
                    $query->where('status', 'pending')->whereHas('offer', fn ($q) => $q->bookable());
                } elseif ($status === 'expired') {
                    // Application::isExpired(): pending + offer no longer bookable.
                    $query->where('status', 'pending')->whereHas('offer', fn ($q) => $q->whereDate('visit_window_end', '<', now()->toDateString()));
                } elseif ($status === 'accepted') {
                    $query->where('status', 'accepted')->whereDoesntHave('visit');
                } else {
                    // 'proposed' / 'scheduled' / 'completed' / 'no_show' —
                    // the only other members of $validStatuses, all real
                    // Visit::$status values.
                    $query->where('status', 'accepted')->whereHas('visit', fn ($q) => $q->where('status', $status));
                }
            })
            ->latest()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $applications->getCollection()->transform(function (Application $application) {
            $application->display_status = $application->displayStatus();

            return $application;
        });

        return view('admin.applications.index', [
            'applications' => $applications,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(Application $application): View
    {
        $application->load(['influencerProfile.user', 'campaign.brandProfile', 'offer', 'offerLocation', 'visit']);

        return view('admin.applications.show', [
            'application' => $application,
            'displayStatus' => $application->displayStatus(),
        ]);
    }

    /**
     * Mirrors the real accept/decline pipeline (BrandApplicationController::
     * updateStatus() / ApplicationController::updateStatus()) instead of a
     * bare status write — an admin accepting an application through here
     * now gets the same conversation creation, offer_accepted/offer_
     * declined/offer_cancelled event logging, Visit::autoScheduleIfDateKnown()
     * call, and notification every real accept/decline gets, so it can't
     * leave an "accepted" application with no chat thread and no path to
     * QR/PIN completion. Same invariant as the brand flow once a Visit
     * exists: this blunt status flip retires in favor of the Visit
     * Override below (or a real VisitController::cancel()), so a
     * scheduled/completed Visit can never end up silently orphaned by an
     * admin changing the application's status underneath it.
     */
    public function updateStatus(Request $request, Application $application): RedirectResponse
    {
        // Deciding an application notifies members about screens that no longer exist: only where the legacy app is served.
        abort_unless((bool) config('app.legacy_ui'), 404);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,accepted,rejected'],
        ]);

        $application->loadMissing('influencerProfile.user', 'campaign.brandProfile', 'offer', 'visit');

        abort_if(
            $application->visit !== null,
            422,
            'This application already has a visit in progress — use the Visit Override below to change it instead.'
        );

        if ($validated['status'] === $application->status) {
            return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Application status updated.');
        }

        $subtitle = $application->offer?->displayName() ?? $application->campaign->name;
        $influencerUser = $application->influencerProfile?->user;
        $brandProfile = $application->campaign->brandProfile;
        $brandTitle = $brandProfile?->business_name ?? 'A brand';
        $brandImage = $brandProfile?->profileImageUrl();

        $application->update(['status' => $validated['status']]);

        if ($validated['status'] === 'accepted') {
            $conversation = Conversation::findOrCreateForApplication($application);
            $conversation->logEvent('offer_accepted', $subtitle, $request->user()->id);

            Visit::autoScheduleIfDateKnown($application, $request->user()->id);

            if ($influencerUser) {
                AppNotification::send(
                    recipient: $influencerUser,
                    type: 'offer_accepted',
                    title: $brandTitle,
                    body: 'Accepted your application: '.$subtitle,
                    url: route('chats.show', $conversation->id, absolute: false),
                    imageUrl: $brandImage
                );
            }
        } elseif ($validated['status'] === 'rejected') {
            $conversation = Conversation::where('application_id', $application->id)->first();
            $isOwnProactiveOffer = $application->initiated_by === 'brand';

            if ($conversation) {
                $conversation->logEvent(
                    $isOwnProactiveOffer ? 'offer_cancelled' : 'offer_declined',
                    $subtitle,
                    $request->user()->id
                );
            }

            if ($influencerUser) {
                AppNotification::send(
                    recipient: $influencerUser,
                    type: $isOwnProactiveOffer ? 'offer_cancelled' : 'offer_declined',
                    title: $brandTitle,
                    body: ($isOwnProactiveOffer ? 'Cancelled their offer: ' : 'Declined your application: ').$subtitle,
                    url: $conversation
                        ? route('chats.show', $conversation->id, absolute: false)
                        : route('offers.index', absolute: false),
                    imageUrl: $brandImage
                );
            }
        }

        return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Application status updated.');
    }

    public function destroy(Application $application): RedirectResponse
    {
        $application->delete();

        return redirect()->route('admin.applications.index')->with('admin_success', 'Application deleted.');
    }

    /**
     * A straight override path, not subject to the same rules the two
     * real parties are (see VisitController's own docblocks) — admin can
     * set the visit to any status directly (never through the QR/PIN
     * matching in VisitController::complete()), force any date, and
     * set/clear either side's rating regardless of the normal mutual-
     * reveal gate. Creates the Visit row on the fly if the application
     * had none yet (Visit::updateOrCreate), so admin can seed one from
     * scratch for support/testing purposes.
     */
    public function updateVisit(Request $request, Application $application): RedirectResponse
    {
        $validated = $request->validate([
            'visit_status' => ['required', 'string', 'in:none,proposed,scheduled,completed,cancelled,no_show'],
            'scheduled_date' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'brand_rated_influencer' => ['nullable', 'in:1,0,'],
            'influencer_rated_brand' => ['nullable', 'in:1,0,'],
            'content_status' => ['nullable', 'in:pending,approved,changes_requested,'],
            'content_url' => ['nullable', 'url'],
            'content_note' => ['nullable', 'string'],
            'content_review_note' => ['nullable', 'string'],
        ]);

        if ($validated['visit_status'] === 'none') {
            $application->visit()->delete();

            return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Visit removed.');
        }

        $toBool = fn (?string $value) => $value === '' || $value === null ? null : (bool) $value;

        $brandRated = $toBool($validated['brand_rated_influencer'] ?? null);
        $influencerRated = $toBool($validated['influencer_rated_brand'] ?? null);

        // Application::scopeCompleted()/isCompleted() (and every stat that
        // depends on them — collaboration score, dashboards, the public-
        // profile completed grid) key off completed_at, not status. Picking
        // "Completed" with the date left blank used to leave completed_at
        // null, so the visit showed "Completed" here while being invisible
        // to every one of those — default it to today rather than let the
        // two fields silently disagree. Treated the same as an absent/null
        // value whether it arrives as null or as an empty string — a blank
        // date input POSTs '', which Laravel's own ConvertEmptyStringsToNull
        // middleware normally turns into null before this runs, but this
        // doesn't rely on that alone.
        $completedAtInput = ($validated['completed_at'] ?? null) === '' ? null : ($validated['completed_at'] ?? null);

        $completedAt = $validated['visit_status'] === 'completed'
            ? ($completedAtInput ?? now()->toDateString())
            : $completedAtInput;

        $contentStatus = ($validated['content_status'] ?? '') === '' ? null : $validated['content_status'];

        Visit::updateOrCreate(
            ['application_id' => $application->id],
            [
                'status' => $validated['visit_status'],
                'scheduled_date' => $validated['scheduled_date'] ?? null,
                'completed_at' => $completedAt,
                'brand_rated_influencer' => $brandRated,
                'brand_rated_influencer_at' => $brandRated !== null ? now() : null,
                'influencer_rated_brand' => $influencerRated,
                'influencer_rated_brand_at' => $influencerRated !== null ? now() : null,
                'content_status' => $contentStatus,
                'content_url' => $validated['content_url'] ?? null,
                'content_note' => $validated['content_note'] ?? null,
                'content_review_note' => $validated['content_review_note'] ?? null,
            ]
        );

        return redirect()->route('admin.applications.show', $application)->with('admin_success', 'Visit updated.');
    }
}
