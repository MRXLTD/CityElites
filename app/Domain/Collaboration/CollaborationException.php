<?php

namespace App\Domain\Collaboration;

use RuntimeException;

/**
 * A rule was broken. `reason` is a stable machine code the API and clients can
 * translate; the message is for logs. Controllers map reasons to HTTP codes.
 */
class CollaborationException extends RuntimeException
{
    /** @param array<string, mixed> $context */
    private function __construct(public readonly string $reason, string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    public static function invalidTransition(Status $from, string $action): self
    {
        return new self('invalid_transition', w('Cannot {action} a collaboration that is {value}.', ['action' => $action, 'value' => $from->value]), ['from' => $from->value, 'action' => $action]);
    }

    public static function forbidden(string $why = 'not_a_party', string $message = 'You are not allowed to do that.'): self
    {
        return new self('forbidden', $message, ['why' => $why]);
    }

    public static function slotFull(): self
    {
        return new self('slot_full', w('That slot has no places left.'));
    }

    public static function alreadyRequested(): self
    {
        return new self('already_requested', w('You already have an active request for this invitation.'));
    }

    public static function notBookable(string $why): self
    {
        return new self('not_bookable', w('This invitation cannot be booked.'), ['why' => $why]);
    }

    /** Higher statuses see a new invitation first; theirs is still to come. */
    public static function notOpenYet(\Carbon\CarbonInterface $opens): self
    {
        return new self('not_open_yet', w('This invitation isn’t open to you yet.'), ['opens_at' => $opens->toIso8601String()]);
    }

    public static function tooManyPictures(): self
    {
        return new self('too_many_pictures', w('You can hand in up to {max} pictures.', ['max' => DeliveryItem::MAX]));
    }

    /** Three times late with the content: no new requests until some of it is in (user decision 2026-12-30). */
    public static function tooMuchOverdue(): self
    {
        return new self('too_much_overdue', w('Hand in the content you still owe first. After that you can request new invitations again.'));
    }

    /** @param array<string, mixed> $reasons */
    public static function notEligible(array $reasons): self
    {
        return new self('not_eligible', w('This one is by personal invitation from the brand. There’s more waiting for you in Discover.'), ['reasons' => $reasons]);
    }

    public static function pass(string $why): self
    {
        return new self('pass_'.$why, w('This card cannot be used: {why}.', ['why' => $why]), ['why' => $why]);
    }

    public static function alreadyRated(): self
    {
        return new self('already_rated', w('You have already rated this collaboration.'));
    }

    /** Pausing waits until these are over. */
    public static function openBookings(): self
    {
        return new self('open_bookings', w('Finish or cancel your open bookings first.'));
    }

    /** Blocking someone waits until the visit is over or called off. */
    public static function upcomingBooking(string $code): self
    {
        return new self('open_bookings', w('You have an upcoming booking together. Cancel it first.'), ['code' => $code]);
    }

    public static function ratingClosed(): self
    {
        return new self('rating_closed', w('The time for rating this collaboration is over.'));
    }

    public static function objectionClosed(): self
    {
        return new self('objection_closed', w('The time to object is over.'));
    }

    public static function tooManyAttempts(): self
    {
        return new self('too_many_attempts', w('Too many attempts. Wait a minute and try again.'));
    }

    public static function slotInUse(): self
    {
        return new self('slot_in_use', w('That date already has bookings, so it cannot be changed or removed.'));
    }

    public static function locationInUse(): self
    {
        return new self('location_in_use', w('A creator is booked at a location you are removing. Keep it until that visit is over.'));
    }

    /** An invitation without a date can never be booked, and drops out of every list. */
    public static function lastDate(): self
    {
        return new self('last_date', w('An invitation keeps at least one date. Add another date first, or pause it.'));
    }

    public static function missing(string $what): self
    {
        return new self('missing_'.$what, w('A {what} is required.', ['what' => $what]));
    }
}
