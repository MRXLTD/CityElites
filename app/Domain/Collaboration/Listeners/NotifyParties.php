<?php

namespace App\Domain\Collaboration\Listeners;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationTransitioned;
use App\Models\AppNotification;
use App\Models\User;

/**
 * Turns collaboration changes into in-app notifications (and web push, via
 * AppNotification::send) for the party who did NOT make the change.
 */
final class NotifyParties
{
    public function handle(CollaborationTransitioned $e): void
    {
        $c = $e->collaboration->loadMissing('offer.campaign', 'influencer.user', 'brand.user');
        $type = $e->event->type;
        $actorId = $e->event->actor_user_id;
        $offer = $c->offer?->displayName() ?? '';
        $brand = $c->brand?->business_name ?? '';
        $creator = $c->influencer ? ($c->influencer->known_as ?: $c->influencer->user?->name) : '';

        $toCreator = fn (string $title, ?string $body = null) => $this->send($c->influencer?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, "/bookings/{$c->code}", $c->brand?->profileImageUrl(), $c->brand?->user);
        $toBrand = fn (string $title, ?string $body = null) => $this->send($c->brand?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, "/requests/{$c->code}", $c->influencer?->profileImageUrl(), $c->influencer?->user);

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
            'changes_requested' => $toCreator("{$brand} asked for changes", (string) str($c->changes_note ?: $offer)->limit(120)),
            'completed', 'auto_released' => ($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator('Collaboration completed'), $toBrand('Collaboration completed', "{$creator} · {$offer}")]
                : $toCreator('Collaboration completed'),
            'no_show' => [$toCreator('Marked as a no-show'), $toBrand('No-show', "{$creator} · {$offer}")],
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
    }

    private function send(?User $to, ?int $actorId, string $type, string $title, ?string $body, string $url, ?string $image, ?User $about): void
    {
        if (! $to || $to->id === $actorId) {
            return;
        }
        AppNotification::send($to, $type, $title, $body, $url, $image, $about);
    }
}
