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
    case Club = 'club';
    case Suggestions = 'suggestions';
    case Numbers = 'numbers';
    case Advertisements = 'advertisements';
    case Results = 'results';
    case ByStatus = 'by_status';
    case Content = 'content';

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
            self::Club => 'The Club',
            self::Suggestions => 'Suggested creators',
            self::Numbers => 'How it’s going',
            self::Advertisements => 'Advertisements',
            self::Results => 'Results of an invitation',
            self::ByStatus => 'Invitations by status',
            self::Content => 'All content in one place',
        };
    }

    /** What a brand reads beside "2 of 5". */
    public function counted(): string
    {
        return match ($this) {
            self::LiveInvitations => w('Live invitations'),
            self::Bookings => w('Bookings a month'),
            self::Invites => w('Creators invited a month'),
            default => $this->label(),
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
            self::Club => 'The list of all creators.',
            self::Suggestions => 'Creators who fit a new invitation.',
            self::Numbers => 'The brand’s numbers on its Home: audience, requests, replies, collaborations.',
            self::Advertisements => 'With the brand’s approval of the content. Those already published stay; none can be published or opened again.',
            self::Results => 'On the invitation’s page: seen, requests, visits and the audience reached.',
            self::ByStatus => 'Only for Insider, Club or City Elite and up. Invitations that have it keep it.',
            self::Content => 'Everything creators delivered, to look through and download. Off: it is still in each booking.',
        };
    }

    /** One you can count; the others are only there or not. */
    public function isCounted(): bool
    {
        return match ($this) {
            self::InstantBook, self::Club, self::Suggestions, self::Numbers, self::Advertisements, self::Results, self::ByStatus, self::Content => false,
            default => true,
        };
    }

    /** As a plan's list says it. */
    public function words(?int $limit): string
    {
        return match ($this) {
            self::LiveInvitations => $limit === null ? w('As many live invitations as you like') : ($limit === 1 ? w('1 live invitation') : w('{limit} live invitations at a time', ['limit' => $limit])),
            self::Bookings => $limit === null ? w('As many bookings as you like') : ($limit === 1 ? w('1 booking a month') : w('{limit} bookings a month', ['limit' => $limit])),
            self::Invites => $limit === null ? w('Invite as many creators as you like') : ($limit === 1 ? w('Invite 1 creator a month') : w('Invite {limit} creators a month', ['limit' => $limit])),
            self::Locations => $limit === null ? w('All your locations') : ($limit === 1 ? w('1 location') : w('{limit} locations', ['limit' => $limit])),
            self::Team => $limit === null ? w('Your entire team') : ($limit === 1 ? w('Just you, without a team') : w('A team of {limit}', ['limit' => $limit])),
            self::InstantBook => w('Instant Book'),
            self::Club => w('The Club, with every creator'),
            self::Suggestions => w('Creators suggested for your invitations'),
            self::Numbers => w('Your numbers, on Home'),
            self::Advertisements => w('Advertisements, with your approval of the content'),
            self::Results => w('Results of every invitation'),
            self::ByStatus => w('Invitations for certain statuses only'),
            self::Content => w('All your content in one place, to download'),
        };
    }

    /**
     * What the dimmed card in its place says, "Included in Plus" above it. Both apps take the
     * words and the photo from here, so nothing about plans waits for an update of the iPhone
     * app (user decision 2026-12-31).
     */
    public function opens(): string
    {
        return match ($this) {
            self::LiveInvitations => w('For more invitations at the same time'),
            self::Bookings => w('For more bookings a month'),
            self::Invites => w('To invite more creators yourself'),
            self::Locations => w('To add another location'),
            self::Team => w('To bring your team along'),
            self::InstantBook => w('To let creators book at once'),
            self::Club => w('To browse every creator in The Club'),
            self::Suggestions => w('To see the creators who fit your invitation'),
            self::Numbers => w('To see how your brand is doing'),
            self::Advertisements => w('To publish advertisements and approve the content'),
            self::Results => w('To see what came of your invitation'),
            self::ByStatus => w('To invite only certain statuses'),
            self::Content => w('To have all your content in one place'),
        };
    }

    /** The photo out of focus behind it. */
    public function photo(): string
    {
        return url('gfx/images/site/'.match ($this) {
            self::LiveInvitations, self::Bookings, self::Results, self::Numbers => 'hero-dining',
            self::Invites, self::Suggestions, self::Club, self::Content => 'hero-phone',
            self::Locations => 'band-terrace',
            self::Team => 'hero-chef',
            self::InstantBook, self::Advertisements, self::ByStatus => 'band-bar',
        }.'.webp');
    }

    /** Why something is refused. An iPhone shows this as it is, so it never asks anybody to pay. */
    public function refusal(string $plan, ?int $limit): string
    {
        if ($limit === null || ! $this->isCounted()) {
            return match ($this) {
                self::LiveInvitations => w('{plan} doesn’t include live invitations.', ['plan' => $plan]),
                self::Bookings => w('{plan} doesn’t include bookings.', ['plan' => $plan]),
                self::Invites => w('{plan} doesn’t include inviting creators.', ['plan' => $plan]),
                self::Locations => w('{plan} doesn’t include another location.', ['plan' => $plan]),
                self::Team => w('{plan} doesn’t include a team.', ['plan' => $plan]),
                self::InstantBook => w('{plan} doesn’t include Instant Book.', ['plan' => $plan]),
                self::Club => w('{plan} doesn’t include the Club.', ['plan' => $plan]),
                self::Suggestions => w('{plan} doesn’t include suggested creators.', ['plan' => $plan]),
                self::Numbers => w('{plan} doesn’t include your numbers.', ['plan' => $plan]),
                self::Advertisements => w('{plan} doesn’t include advertisements.', ['plan' => $plan]),
                self::Results => w('{plan} doesn’t include results.', ['plan' => $plan]),
                self::ByStatus => w('{plan} doesn’t include invitations for certain statuses.', ['plan' => $plan]),
                self::Content => w('{plan} doesn’t include all content in one place.', ['plan' => $plan]),
            };
        }
        return match ($this) {
            self::LiveInvitations => $limit === 1 ? w('{plan} includes 1 live invitation at a time.', ['plan' => $plan]) : w('{plan} includes {limit} live invitations at a time.', ['plan' => $plan, 'limit' => $limit]),
            self::Bookings => $limit === 1 ? w('{plan} includes 1 booking a month, and you’ve reached that.', ['plan' => $plan]) : w('{plan} includes {limit} bookings a month, and you’ve reached that.', ['plan' => $plan, 'limit' => $limit]),
            self::Invites => $limit === 1 ? w('{plan} includes inviting 1 creator a month, and you’ve reached that.', ['plan' => $plan]) : w('{plan} includes inviting {limit} creators a month, and you’ve reached that.', ['plan' => $plan, 'limit' => $limit]),
            self::Locations => $limit === 1 ? w('{plan} includes 1 location.', ['plan' => $plan]) : w('{plan} includes {limit} locations.', ['plan' => $plan, 'limit' => $limit]),
            self::Team => $limit === 1 ? w('{plan} doesn’t include a team.', ['plan' => $plan]) : w('{plan} includes a team of {limit}.', ['plan' => $plan, 'limit' => $limit]),
            default => w('{plan} doesn’t include this.', ['plan' => $plan]),
        };
    }
}
