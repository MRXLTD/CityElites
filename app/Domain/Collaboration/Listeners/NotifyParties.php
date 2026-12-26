<?php

namespace App\Domain\Collaboration\Listeners;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationTransitioned;
use App\Domain\Collaboration\Reputation;
use App\Domain\Notices\AdminAlerts;
use App\Models\AppNotification;
use App\Models\User;

/**
 * Turns collaboration changes into in-app notifications (with push and email,
 * via AppNotification::send) for the party who did NOT make the change.
 */
final class NotifyParties
{
    /** What a creator's status is worked out from (Reputation). */
    private const MOVES_A_STATUS = ['completed', 'auto_released', 'cancelled', 'no_show', 'not_delivered', 'disputed', 'checked_in', 'rated', 'ratings_revealed', 'rating_changed', 'status_changed'];

    public function handle(CollaborationTransitioned $e): void
    {
        $c = $e->collaboration->loadMissing('offer.campaign', 'influencer.user', 'brand.user');
        $type = $e->event->type;
        $actorId = $e->event->actor_user_id;
        // Their status may be another one now: the lists sorted by it go by what the profile says.
        if ($c->influencer && in_array($type, self::MOVES_A_STATUS, true)) {
            Reputation::forCreator($c->influencer);
        }
        $offer = $c->offer?->displayName() ?? '';
        $brand = $c->brand?->business_name ?? '';
        $creator = $c->influencer ? ($c->influencer->known_as ?: $c->influencer->user?->name) : '';

        $toCreator = fn (string $title, ?string $body = null) => $this->send($c->influencer?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, "/bookings/{$c->code}", $c->brand?->profileImageUrl(), $c->brand?->user, $c);
        $toBrand = fn (string $title, ?string $body = null) => $this->send($c->brand?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, "/requests/{$c->code}", $c->influencer?->profileImageUrl(), $c->influencer?->user, $c);

        match ($type) {
            'requested', 'waitlisted' => $actorId === $c->brandUserId()
                ? $toCreator("{$brand} invited you")
                : $toBrand("{$creator} requested a spot"),
            'confirmed' => ($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator("Your booking with {$brand} is confirmed"), $toBrand('A booking is confirmed', "{$creator} · {$offer}")]
                : ($actorId === $c->influencerUserId() || $e->event->from_status === null
                ? $toBrand("{$creator} is booked in")
                : $toCreator("{$brand} confirmed your booking")),
            // A promoted place is a request again: the side that has to decide hears about it too.
            'promoted' => [$toCreator('A spot opened up for you'), $toBrand("{$creator} moved up from the waitlist")],
            'declined' => $actorId === $c->brandUserId() ? $toCreator("{$brand} declined your request") : $toBrand("{$creator} declined your invitation"),
            'cancelled' => [$toCreator("Booking cancelled"), $toBrand("Booking cancelled", "{$creator} · {$offer}")],
            'checked_in' => ($e->event->payload['method'] ?? null) === 'admin'
                ? [$toCreator("Your visit to {$brand} is recorded"), $toBrand('A visit is recorded', "{$creator} · {$offer}")]
                : $toCreator("You're checked in at {$brand}"),
            'delivered' => $toBrand(! empty($e->event->payload['resubmitted']) ? "{$creator} resubmitted their content" : "{$creator} delivered their content"),
            'changes_requested' => $toCreator($c->requiresContentApproval() ? "{$brand} asked for changes" : "{$brand} says something is missing", (string) str($c->changes_note ?: $offer)->limit(120)),
            // A review completed by itself; the brand hears about an objection settled in the creator's favour with 'checked_in'.
            'completed', 'auto_released' => ($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator('Collaboration completed'), $toBrand('Collaboration completed', "{$creator} · {$offer}")]
                : $toCreator('Collaboration completed'),
            'no_show' => match ($e->event->payload['by'] ?? null) {
                'admin' => [$toCreator('We looked into it: the no-show stands'), $toBrand('We looked into it: the no-show stands', "{$creator} · {$offer}")],
                'brand' => $toCreator("{$brand} says you didn't come", 'If that is wrong, tell us within 7 days.'),
                default => $toBrand("{$creator} says they didn't come"),
            },
            'arrival_asked' => ($e->event->payload['of'] ?? null) === 'creator'
                ? $toCreator("Did you visit {$brand}?", 'Nobody scanned your card. Tell us whether you were there.')
                : $toBrand("Did {$creator} come?", "Nobody scanned their card. {$offer}"),
            'unresolved' => [$toCreator('A booking has closed', "Nobody told us whether the visit took place. {$offer}"), $toBrand('A booking has closed', "Nobody told us whether the visit took place. {$creator} · {$offer}")],
            'disputed' => $toBrand("{$creator} says they were there", 'Our team looks into it and decides.'),
            'answer_reminder' => $toBrand("{$creator} is waiting for your answer"),
            'terms_updated' => $toCreator("{$brand} changed the invitation", "Your request goes on with the new terms. {$offer}"),
            'terms_proposed' => $toCreator("{$brand} changed the terms", 'Accept them, or keep what you agreed on.'),
            'terms_accepted' => $toBrand("{$creator} accepted the new terms"),
            'terms_kept' => $toBrand("{$creator} keeps the agreed terms"),
            'delivery_reminder' => $toCreator('Your content is due tomorrow', "{$brand} · {$offer}"),
            'delivery_overdue' => [$toCreator('Your content is overdue', "{$brand} now decides whether to give you more time."), $toBrand("{$creator} hasn't delivered", 'Give more time, or close the booking.')],
            'delivery_extended' => $toCreator("{$brand} gives you more time"),
            'not_delivered' => $toCreator('Closed as not delivered', "{$brand} · {$offer}"),
            'expired' => $c->initiated_by === 'brand'
                ? [$toCreator('An invitation expired', "{$brand} · {$offer}"), $toBrand('Your invitation expired', "{$creator} · {$offer}")]
                : $toCreator('Your request expired'),
            'reschedule_requested' => $actorId === $c->brandUserId()
                ? $toCreator("{$brand} proposed another date")
                : $toBrand("{$creator} proposed another date"),
            'rescheduled' => match (true) {
                ($e->event->payload['by'] ?? null) === 'admin' => [$toCreator('Your booking has a new date'), $toBrand('A booking has a new date', "{$creator} · {$offer}")],
                $actorId === $c->brandUserId() => $toCreator("{$brand} accepted the new date"),
                default => $toBrand("{$creator} accepted the new date"),
            },
            'reschedule_declined' => $actorId === $c->brandUserId() ? $toCreator('The date stays as it was') : $toBrand('The date stays as it was', "{$creator} · {$offer}"),
            'ratings_revealed' => [$toCreator('Ratings are in', "See how {$brand} rated your visit"), $toBrand('Ratings are in', "See how {$creator} rated the visit")],
            default => null,
        };

        // What the team hears about: a no-show to settle, and a brand that keeps calling off late.
        if ($type === 'disputed') {
            AdminAlerts::disputed($c);
        }
        if ($type === 'cancelled' && $c->late_cancel && $c->cancelled_by === 'brand') {
            AdminAlerts::lateBrand($c);
        }
    }

    private function send(?User $to, ?int $actorId, string $type, string $title, ?string $body, string $url, ?string $image, ?User $about, Collaboration $booking): void
    {
        if (! $to || $to->id === $actorId) {
            return;
        }
        AppNotification::send($to, $type, $title, $body, $url, $image, $about, $booking);
    }
}
