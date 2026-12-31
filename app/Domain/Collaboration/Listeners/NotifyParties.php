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
                ? $toCreator($c->walk_in ? w('Welcome to {brand}', ['brand' => $brand]) : w('{brand} invited you', ['brand' => $brand]), $c->walk_in ? w('Agree to the invitation and you are checked in. {offer}', ['offer' => $offer]) : null)
                : $toBrand($c->is_gift ? w('{creator} would like your gift', ['creator' => $creator]) : w('{creator} requested a spot', ['creator' => $creator]), $this->before($c, $offer)),
            'confirmed' => $c->is_gift
                ? ($actorId === $c->influencerUserId() ? $toBrand(w('{creator} has your gift', ['creator' => $creator])) : $toCreator($c->giftBy() === 'post' ? w('It’s yours: where shall we send it?') : w('It’s yours'), "{$brand} · {$offer}"))
                : (($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator(w('Your booking with {brand} is confirmed', ['brand' => $brand])), $toBrand(w('A booking is confirmed'), "{$creator} · {$offer}")]
                : ($actorId === $c->influencerUserId() || $e->event->from_status === null
                ? ($c->walk_in ? null : $toBrand(w('{creator} is booked in', ['creator' => $creator])))
                : $toCreator(w('{brand} confirmed your booking', ['brand' => $brand])))),
            // A promoted place is a request again: the side that has to decide hears about it too.
            'promoted' => [$toCreator(w('A spot opened up for you')), $toBrand(w('{creator} moved up from the waitlist', ['creator' => $creator]))],
            'declined' => $actorId === $c->brandUserId() ? $toCreator(w('{brand} declined your request', ['brand' => $brand])) : $toBrand(w('{creator} declined your invitation', ['creator' => $creator])),
            'cancelled' => [$toCreator(w('Booking cancelled')), $toBrand(w('Booking cancelled'), "{$creator} · {$offer}")],
            'checked_in' => ($e->event->payload['method'] ?? null) === 'walk_in' && $actorId === $c->influencerUserId()
                ? $toBrand(w('{creator} agreed and is checked in', ['creator' => $creator]))
                : (($e->event->payload['method'] ?? null) === 'admin'
                ? [$toCreator(w('Your visit to {brand} is recorded', ['brand' => $brand])), $toBrand(w('A visit is recorded'), "{$creator} · {$offer}")]
                : (($e->event->payload['method'] ?? null) === 'started' ? $toBrand(w('{creator} has started', ['creator' => $creator]), w('Confirm it, or tell us if it didn’t happen. {offer}', ['offer' => $offer])) : $toCreator(w('You\'re checked in at {brand}', ['brand' => $brand])))),
            'start_confirmed' => $toCreator(w('{brand} confirmed your start', ['brand' => $brand])),
            'delivered' => $toBrand(! empty($e->event->payload['resubmitted']) ? w('{creator} resubmitted their content', ['creator' => $creator]) : w('{creator} delivered their content', ['creator' => $creator])),
            'changes_requested' => $toCreator($c->requiresContentApproval() ? w('{brand} asked for changes', ['brand' => $brand]) : w('{brand} says something is missing', ['brand' => $brand]), (string) str($c->changes_note ?: $offer)->limit(120)),
            'received' => $toBrand(w('{creator} has received your gift', ['creator' => $creator])),
            'gift_address' => $toBrand(! empty($e->event->payload['changed']) ? w('{creator} corrected their address', ['creator' => $creator]) : w('{creator} gave their address', ['creator' => $creator]), w('Now you can send it. {offer}', ['offer' => $offer])),
            'gift_sent' => $toCreator(w('{brand} has sent your gift', ['brand' => $brand]), $c->gift_note ?: $offer),
            'gift_address_reminder' => $toCreator(w('Your gift needs an address'), "{$brand} · {$offer}"),
            'gift_send_reminder' => $toBrand(w('{creator} is waiting for your gift', ['creator' => $creator])),
            'gift_arrived_reminder' => $toCreator(w('Has your gift arrived?'), "{$brand} · {$offer}"),
            'gift_lapsed' => [$toCreator(w('A gift has gone to somebody else'), w('It never got an address. {brand} · {offer}', ['brand' => $brand, 'offer' => $offer])), $toBrand(w('A gift is free again'), w('{creator} gave no address. {offer}', ['creator' => $creator, 'offer' => $offer]))],
            // A review completed by itself; the brand hears about an objection settled in the creator's favour with 'checked_in'.
            'completed', 'auto_released' => ($e->event->payload['by'] ?? null) === 'admin'
                ? [$toCreator(w('Collaboration completed')), $toBrand(w('Collaboration completed'), "{$creator} · {$offer}")]
                : ($c->is_gift ? null : $toCreator(w('Collaboration completed'), w('How was it? Rate {brand} within 7 days.', ['brand' => $brand]))),
            'no_show' => match ($e->event->payload['by'] ?? null) {
                'admin' => [$toCreator(w('We looked into it: the no-show stands')), $toBrand(w('We looked into it: the no-show stands'), "{$creator} · {$offer}")],
                'brand' => $toCreator(w('{brand} says you didn\'t come', ['brand' => $brand]), w('If that is wrong, tell us within 7 days.')),
                default => $toBrand(w('{creator} says they didn\'t come', ['creator' => $creator])),
            },
            'arrival_asked' => ($e->event->payload['of'] ?? null) === 'creator'
                ? ($c->isRemote() ? $toCreator(w('Did your collaboration with {brand} take place?', ['brand' => $brand]), w('Nobody started it. Tell us whether it took place.')) : $toCreator(w('Did you visit {brand}?', ['brand' => $brand]), w('Nobody scanned your card. Tell us whether you were there.')))
                : ($c->isRemote() ? $toBrand(w('Did your collaboration with {creator} take place?', ['creator' => $creator]), w('They haven’t started it. {offer}', ['offer' => $offer])) : $toBrand(w('Did {creator} come?', ['creator' => $creator]), w('Nobody scanned their card. {offer}', ['offer' => $offer]))),
            'unresolved' => [$toCreator(w('A booking has closed'), w('Nobody told us whether the visit took place. {offer}', ['offer' => $offer])), $toBrand(w('A booking has closed'), w('Nobody told us whether the visit took place. {creator} · {offer}', ['creator' => $creator, 'offer' => $offer]))],
            'disputed' => $toBrand(w('{creator} says they were there', ['creator' => $creator]), w('Our team looks into it and decides.')),
            'answer_reminder' => $c->initiated_by === 'brand' ? $toCreator(w('{brand} is waiting for your answer', ['brand' => $brand])) : $toBrand(w('{creator} is waiting for your answer', ['creator' => $creator])),
            'terms_updated' => $toCreator(w('{brand} changed the invitation', ['brand' => $brand]), w('Your request goes on with the new terms. {offer}', ['offer' => $offer])),
            'terms_proposed' => ($e->event->payload['changed'] ?? null) === ['location']
                ? $toCreator(w('{brand} has another address for your booking', ['brand' => $brand]), w('Agree to it, or keep the one you know.'))
                : $toCreator(w('{brand} changed the terms', ['brand' => $brand]), w('Accept them, or keep what you agreed on.')),
            'terms_accepted' => $toBrand(w('{creator} accepted the new terms', ['creator' => $creator])),
            'terms_kept' => $toBrand(w('{creator} keeps the agreed terms', ['creator' => $creator])),
            'delivery_reminder' => $toCreator(Terms::isFlexible($c->agreed()) ? w('Don’t forget your content for {brand}', ['brand' => $brand]) : w('Your content is due tomorrow'), "{$brand} · {$offer}"),
            'delivery_overdue' => [$toCreator(w('Your content is overdue'), w('{brand} now decides whether to give you more time.', ['brand' => $brand])), $toBrand(w('{creator} hasn\'t delivered', ['creator' => $creator]), w('Give more time, or close the booking.'))],
            'delivery_extended' => $toCreator(w('{brand} gives you more time', ['brand' => $brand])),
            'not_delivered' => $toCreator(w('Closed as not delivered'), "{$brand} · {$offer}"),
            'expired' => $c->initiated_by === 'brand'
                ? [$toCreator(w('An invitation expired'), "{$brand} · {$offer}"), $toBrand(w('Your invitation expired'), "{$creator} · {$offer}")]
                : $toCreator(w('Your request expired')),
            'reschedule_requested' => $actorId === $c->brandUserId()
                ? $toCreator(w('{brand} proposed another date', ['brand' => $brand]))
                : $toBrand(w('{creator} proposed another date', ['creator' => $creator])),
            'rescheduled' => match (true) {
                ($e->event->payload['by'] ?? null) === 'admin' => [$toCreator(w('Your booking has a new date')), $toBrand(w('A booking has a new date'), "{$creator} · {$offer}")],
                $actorId === $c->brandUserId() => $toCreator(w('{brand} accepted the new date', ['brand' => $brand])),
                default => $toBrand(w('{creator} accepted the new date', ['creator' => $creator])),
            },
            'reschedule_declined' => $actorId === $c->brandUserId() ? $toCreator(w('The date stays as it was')) : $toBrand(w('The date stays as it was'), "{$creator} · {$offer}"),
            'ratings_revealed' => [$toCreator(w('Ratings are in'), w('See how {brand} rated your visit', ['brand' => $brand])), $toBrand(w('Ratings are in'), w('See how {creator} rated the visit', ['creator' => $creator]))],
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
            'declined' => w('You declined them before. {offer}', ['offer' => $offer]),
            'late_cancel' => w('They cancelled late the last time. {offer}', ['offer' => $offer]),
            'no_show' => w('They didn’t come the last time. {offer}', ['offer' => $offer]),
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
