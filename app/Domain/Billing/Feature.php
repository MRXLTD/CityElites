<?php

namespace App\Domain\Billing;

/**
 * What a plan can include, leave out or limit (Admin → Plans, user decision
 * 2026-12-25). A new part of the app that a plan may leave out gets a case
 * here and one `Plans::require()` where it is used.
 */
enum Feature: string
{
    case LiveInvitations = 'live_invitations';
    case Bookings = 'bookings';
    case Invites = 'invites';
    case Locations = 'locations';
    case Team = 'team';
    case InstantBook = 'instant_book';
    case Tonight = 'tonight';
    case Club = 'club';
    case Suggestions = 'suggestions';

    /** Its name in the admin. */
    public function label(): string
    {
        return match ($this) {
            self::LiveInvitations => 'Live invitations',
            self::Bookings => 'Bookings a month',
            self::Invites => 'Creators invited a month',
            self::Locations => 'Locations',
            self::Team => 'People in the team',
            self::InstantBook => 'Instant Book',
            self::Tonight => 'Places for tonight',
            self::Club => 'The Club',
            self::Suggestions => 'Suggested creators',
        };
    }

    /** What the admin has to know about it. */
    public function hint(): string
    {
        return match ($this) {
            self::LiveInvitations => 'At the same time. Those already live stay when a brand has less than before.',
            self::Bookings => 'Confirmed since the 1st of the month. A creator’s yes to an invitation always counts, and is never refused.',
            self::Invites => 'Since the 1st of the month.',
            self::Locations => 'Locations a brand has stay; it can’t add more.',
            self::Team => 'With whoever opened the brand, and open invitations.',
            self::InstantBook => 'Off: dates that had it take requests instead.',
            self::Tonight => 'A free place on the same day, told to creators nearby and booked at once.',
            self::Club => 'The list of all creators.',
            self::Suggestions => 'Creators who fit a new invitation.',
        };
    }

    /** One you can count; the others are only there or not. */
    public function isCounted(): bool
    {
        return match ($this) {
            self::InstantBook, self::Club, self::Suggestions => false,
            default => true,
        };
    }

    /** As a plan's list says it. */
    public function words(?int $limit): string
    {
        $n = fn (string $one, string $many) => $limit === 1 ? "1 {$one}" : "{$limit} {$many}";

        return match ($this) {
            self::LiveInvitations => $limit === null ? 'As many live invitations as you like' : $n('live invitation', 'live invitations at a time'),
            self::Bookings => $limit === null ? 'As many bookings as you like' : $n('booking a month', 'bookings a month'),
            self::Invites => $limit === null ? 'Invite as many creators as you like' : 'Invite '.$n('creator a month', 'creators a month'),
            self::Locations => $limit === null ? 'All your locations' : $n('location', 'locations'),
            self::Team => $limit === null ? 'Your entire team' : ($limit === 1 ? 'Just you, without a team' : "A team of {$limit}"),
            self::InstantBook => 'Instant Book',
            self::Tonight => 'Places for tonight, told to creators nearby',
            self::Club => 'The Club, with every creator',
            self::Suggestions => 'Creators suggested for your invitations',
        };
    }

    /** Why something is refused. An iPhone shows this as it is, so it never asks anybody to pay. */
    public function refusal(string $plan, ?int $limit): string
    {
        if ($limit === null || ! $this->isCounted()) {
            return match ($this) {
                self::LiveInvitations => "{$plan} doesn’t include live invitations.",
                self::Bookings => "{$plan} doesn’t include bookings.",
                self::Invites => "{$plan} doesn’t include inviting creators.",
                self::Locations => "{$plan} doesn’t include another location.",
                self::Team => "{$plan} doesn’t include a team.",
                self::InstantBook => "{$plan} doesn’t include Instant Book.",
                self::Tonight => "{$plan} doesn’t include places for tonight.",
                self::Club => "{$plan} doesn’t include the Club.",
                self::Suggestions => "{$plan} doesn’t include suggested creators.",
            };
        }
        $n = fn (string $one, string $many) => $limit === 1 ? "1 {$one}" : "{$limit} {$many}";

        return match ($this) {
            self::LiveInvitations => "{$plan} includes ".$n('live invitation', 'live invitations').' at a time.',
            self::Bookings => "{$plan} includes ".$n('booking', 'bookings').' a month, and you’ve reached that.',
            self::Invites => "{$plan} includes inviting ".$n('creator', 'creators').' a month, and you’ve reached that.',
            self::Locations => "{$plan} includes ".$n('location', 'locations').'.',
            self::Team => $limit === 1 ? "{$plan} doesn’t include a team." : "{$plan} includes a team of {$limit}.",
            default => "{$plan} doesn’t include this.",
        };
    }
}
