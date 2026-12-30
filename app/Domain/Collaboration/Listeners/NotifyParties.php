<?php

namespace App\Domain\Collaboration\Listeners;

use App\Domain\Collaboration\AskingAgain;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationTransitioned;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Terms;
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
        $c = $e->collaboration->loadMissing('offer', 'influencer.user', 'brand.user');
        $type = $e->event->type;
        $actorId = $e->event->actor_user_id;
        // Their status may be another one now: the lists sorted by it go by what the profile says.
        if ($c->influencer && in_array($type, self::MOVES_A_STATUS, true)) {
            Reputation::forCreator($c->influencer);
        }
        $offer = $c->offer?->displayName() ?? '';
        $brand = $c->brand?->business_name ?? '';
        $creator = $c->influencer ? ($c->influencer->known_as ?: $c->influencer->user?->name) : '';

        // A change both agreed to is read in their conversation, where there may be something to write (user decision 2026-12-30).
        $agreed = in_array($type, ['rescheduled', 'terms_accepted'], true) ? "/inbox/{$c->code}" : null;
        $toCreator = fn (string $title, ?string $body = null) => $this->send($c->influencer?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, $agreed ?? "/bookings/{$c->code}", $c->brand?->profileImageUrl(), $c->brand?->user, $c);
        $toBrand = fn (string $title, ?string $body = null) => $this->send($c->brand?->user, $actorId, "v2_{$type}", $title, $body ?? $offer, $agreed ?? "/requests/{$c->code}", $c->influencer?->profileImageUrl(), $c->influencer?->user, $c);

        match ($type) {
            'requested', 'waitlisted' => $actorId === $c->brandUserId()
                ? $toCreator($c->walk_in ? "Welcome to {$brand}" : "{$brand} invited you", $c->walk_in ? "Agree to the invitation and you are checked in. {$offer}" : null)
                : $toBrand($c->is_gift ? "{$creator} would like your gift" : "{$creator} requested a spot", $this->before($c, $offer)),
            'confirmed' => $c->is_gift
                ? ($actorId === $c->influencerUserId() ? $toBrand("{$creator} has your gift") : $toCreator($c->giftBy() === 'post' ? 'It’s yours: where shall we send it?' : 'It’s yours', "{$brand} · {$offer}"))
                : (($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator("Your booking with {$brand} is confirmed"), $toBrand('A booking is confirmed', "{$creator} · {$offer}")]
                : ($actorId === $c->influencerUserId() || $e->event->from_status === null
                ? ($c->walk_in ? null : $toBrand("{$creator} is booked in"))
                : $toCreator("{$brand} confirmed your booking"))),
            // A promoted place is a request again: the side that has to decide hears about it too.
            'promoted' => [$toCreator('A spot opened up for you'), $toBrand("{$creator} moved up from the waitlist")],
            'declined' => $actorId === $c->brandUserId() ? $toCreator("{$brand} declined your request") : $toBrand("{$creator} declined your invitation"),
            'cancelled' => [$toCreator("Booking cancelled"), $toBrand("Booking cancelled", "{$creator} · {$offer}")],
            'checked_in' => ($e->event->payload['method'] ?? null) === 'walk_in' && $actorId === $c->influencerUserId()
                ? $toBrand("{$creator} agreed and is checked in")
                : (($e->event->payload['method'] ?? null) === 'admin'
                ? [$toCreator("Your visit to {$brand} is recorded"), $toBrand('A visit is recorded', "{$creator} · {$offer}")]
                : (($e->event->payload['method'] ?? null) === 'started' ? $toBrand("{$creator} has started", "Confirm it, or tell us if it didn’t happen. {$offer}") : $toCreator("You're checked in at {$brand}"))),
            'start_confirmed' => $toCreator("{$brand} confirmed your start"),
            'delivered' => $toBrand(! empty($e->event->payload['resubmitted']) ? "{$creator} resubmitted their content" : "{$creator} delivered their content"),
            'changes_requested' => $toCreator($c->requiresContentApproval() ? "{$brand} asked for changes" : "{$brand} says something is missing", (string) str($c->changes_note ?: $offer)->limit(120)),
            'received' => $toBrand("{$creator} has received your gift"),
            'gift_address' => $toBrand(! empty($e->event->payload['changed']) ? "{$creator} corrected their address" : "{$creator} gave their address", "Now you can send it. {$offer}"),
            'gift_sent' => $toCreator("{$brand} has sent your gift", $c->gift_note ?: $offer),
            'gift_address_reminder' => $toCreator('Your gift needs an address', "{$brand} · {$offer}"),
            'gift_send_reminder' => $toBrand("{$creator} is waiting for your gift"),
            'gift_arrived_reminder' => $toCreator('Has your gift arrived?', "{$brand} · {$offer}"),
            'gift_lapsed' => [$toCreator('A gift has gone to somebody else', "It never got an address. {$brand} · {$offer}"), $toBrand('A gift is free again', "{$creator} gave no address. {$offer}")],
            // A review completed by itself; the brand hears about an objection settled in the creator's favour with 'checked_in'.
            'completed', 'auto_released' => ($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator('Collaboration completed'), $toBrand('Collaboration completed', "{$creator} · {$offer}")]
                : ($c->is_gift ? null : $toCreator('Collaboration completed', "How was it? Rate {$brand} within 7 days.")),
            'no_show' => match ($e->event->payload['by'] ?? null) {
                'admin' => [$toCreator('We looked into it: the no-show stands'), $toBrand('We looked into it: the no-show stands', "{$creator} · {$offer}")],
                'brand' => $toCreator("{$brand} says you didn't come", 'If that is wrong, tell us within 7 days.'),
                default => $toBrand("{$creator} says they didn't come"),
            },
            'arrival_asked' => ($e->event->payload['of'] ?? null) === 'creator'
                ? ($c->isRemote() ? $toCreator("Did your collaboration with {$brand} take place?", 'Nobody started it. Tell us whether it took place.') : $toCreator("Did you visit {$brand}?", 'Nobody scanned your card. Tell us whether you were there.'))
                : ($c->isRemote() ? $toBrand("Did your collaboration with {$creator} take place?", "They haven’t started it. {$offer}") : $toBrand("Did {$creator} come?", "Nobody scanned their card. {$offer}")),
            'unresolved' => [$toCreator('A booking has closed', "Nobody told us whether the visit took place. {$offer}"), $toBrand('A booking has closed', "Nobody told us whether the visit took place. {$creator} · {$offer}")],
            'disputed' => $toBrand("{$creator} says they were there", 'Our team looks into it and decides.'),
            'answer_reminder' => $c->initiated_by === 'brand' ? $toCreator("{$brand} is waiting for your answer") : $toBrand("{$creator} is waiting for your answer"),
            'terms_updated' => $toCreator("{$brand} changed the invitation", "Your request goes on with the new terms. {$offer}"),
            'terms_proposed' => ($e->event->payload['changed'] ?? null) === ['location']
                ? $toCreator("{$brand} has another address for your booking", 'Agree to it, or keep the one you know.')
                : $toCreator("{$brand} changed the terms", 'Accept them, or keep what you agreed on.'),
            'terms_accepted' => $toBrand("{$creator} accepted the new terms"),
            'terms_kept' => $toBrand("{$creator} keeps the agreed terms"),
            'delivery_reminder' => $toCreator(Terms::isFlexible($c->agreed()) ? "Don’t forget your content for {$brand}" : 'Your content is due tomorrow', "{$brand} · {$offer}"),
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

    /** Whoever asks again: the brand reads what happened the last time. */
    private function before(Collaboration $c, string $offer): ?string
    {
        $said = AskingAgain::note(Collaboration::query()->where('offer_id', $c->offer_id)->where('influencer_profile_id', $c->influencer_profile_id)->where('id', '<', $c->id)->get());

        return match ($said) {
            'declined' => "You declined them before. {$offer}",
            'late_cancel' => "They cancelled late the last time. {$offer}",
            'no_show' => "They didn’t come the last time. {$offer}",
            default => null,
        };
    }

    private function send(?User $to, ?int $actorId, string $type, string $title, ?string $body, string $url, ?string $image, ?User $about, Collaboration $booking): void
    {
        if (! $to || $to->id === $actorId) {
            return;
        }
        AppNotification::send($to, $type, $title, $body, $url, $image, $about, $booking);
    }
}
