<?php

namespace App\Domain\Notices;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What someone can be told about. Every kind has two switches in App settings,
 * Email and Push (user decision 2026-12-25); one that was never touched is on.
 * Support's answers have no switch: the member asked for them.
 */
final class NoticeKind
{
    public const LABELS = [
        'requests' => 'Requests and answers',
        'bookings' => 'Changes and cancellations',
        'reminders' => 'Reminders',
        'messages' => 'Messages',
        'invitations' => 'New invitations',
        'news' => 'News',
    ];

    /** Emails to each admin's own login address; everyone turns their own off (Admin → Your account). */
    public const ADMIN_LABELS = [
        'applications' => 'Requests to join',
        'contact' => 'Messages from the contact form',
        'support' => 'Support requests',
        'reports' => 'Reports about members, invitations and conversations',
        'bookings' => 'Bookings that need a decision, and brands that keep cancelling late',
        'errors' => 'New errors on the site or in the app',
    ];

    /** What a brand's staff don't hear: the plan and the membership are its managers' (user decision 2026-12-30). */
    public static function isForManagers(string $type): bool
    {
        return str_starts_with($type, 'plan_') || in_array($type, ['brand_approved', 'warning'], true);
    }

    /** Everything else about a booking is a change to it. */
    private const OF = [
        'message' => 'messages',
        'new_invitation' => 'invitations',
        'announcement' => 'news',
        'v2_requested' => 'requests',
        'v2_waitlisted' => 'requests',
        'v2_promoted' => 'requests',
        'v2_confirmed' => 'requests',
        'v2_declined' => 'requests',
        'v2_expired' => 'requests',
        'v2_conversation_opened' => 'requests',
        'v2_reminder' => 'reminders',
        'v2_today' => 'reminders',
        'v2_answer_reminder' => 'reminders',
        'v2_arrival_asked' => 'reminders',
        'v2_delivery_reminder' => 'reminders',
        'v2_delivery_overdue' => 'reminders',
        'v2_gift_address_reminder' => 'reminders',
        'v2_gift_send_reminder' => 'reminders',
        'v2_gift_arrived_reminder' => 'reminders',
        'support_reply' => null,
        'support_closed' => null,
        'brand_approved' => null,
        'warning' => null,
        'team_owner' => null,
        // Their plan and what it costs: emails of their own (PlanMail), nothing to switch off.
        'plan_ending' => null,
        'plan_ended' => null,
        'plan_payment' => null,
        'plan_gift' => null,
    ];

    /**
     * No email of their own: read on the spot, or sent in another way (unread
     * messages after an hour, new invitations once a week, support by itself).
     */
    private const NO_EMAIL = ['message', 'new_invitation', 'v2_checked_in', 'v2_today', 'support_reply', 'support_closed', 'brand_approved', 'warning'];

    public static function of(string $type): ?string
    {
        return array_key_exists($type, self::OF) ? self::OF[$type] : 'bookings';
    }

    public static function hasEmail(string $type): bool
    {
        return ! in_array($type, self::NO_EMAIL, true);
    }

    /** @return list<string> the kinds this account can be told about, in the order of App settings */
    public static function for(User $user): array
    {
        return match ($user->account_type) {
            'admin' => array_keys(self::ADMIN_LABELS),
            'brand', 'team' => array_values(array_diff(array_keys(self::LABELS), ['invitations'])),
            default => array_keys(self::LABELS),
        };
    }

    /** @param 'email'|'push' $channel */
    public static function wants(User $user, ?string $kind, string $channel): bool
    {
        return $kind === null || (bool) ($user->notification_settings[$kind][$channel] ?? true);
    }

    /** What App settings says below a kind's name. */
    private static function hint(User $user, string $kind): string
    {
        $brand = $user->isBrandSide();

        return match ($kind) {
            'requests' => $brand ? w('A creator asks for a spot or answers your invitation.') : w('A brand answers your request or invites you.'),
            'bookings' => w('A new date, new terms, a cancellation, content and ratings.'),
            'reminders' => $brand ? w('The day before a visit, and what waits for your answer.') : w('The day before a visit, and before your content is due.'),
            'messages' => w('The email comes once, when a message has waited for an hour.'),
            'invitations' => w('Push at most twice a day, and one email a week.'),
            'news' => w('What is new here, now and then.'),
            default => '',
        };
    }

    /** @return list<array{kind: string, label: string, hint: string, email: bool, push: bool}> */
    public static function settings(User $user): array
    {
        return array_map(fn (string $kind) => [
            'kind' => $kind,
            'label' => w((self::LABELS + self::ADMIN_LABELS)[$kind]),
            'hint' => self::hint($user, $kind),
            'email' => self::wants($user, $kind, 'email'),
            'push' => self::wants($user, $kind, 'push'),
        ], self::for($user));
    }

    /** @param array<string, array{email?: bool, push?: bool}> $changes only what changes */
    public static function save(User $user, array $changes): void
    {
        // One after the other: two switches tapped at once are both kept.
        $settings = DB::transaction(function () use ($user, $changes) {
            $settings = User::query()->whereKey($user->id)->lockForUpdate()->first(['id', 'notification_settings'])->notification_settings ?? [];
            foreach (array_intersect_key($changes, array_flip(self::for($user))) as $kind => $channels) {
                foreach (['email', 'push'] as $channel) {
                    if (array_key_exists($channel, $channels)) {
                        $settings[$kind][$channel] = (bool) $channels[$channel];
                    }
                }
            }
            User::query()->whereKey($user->id)->update(['notification_settings' => $settings === [] ? null : json_encode($settings)]);

            return $settings;
        });
        $user->forceFill(['notification_settings' => $settings ?: null])->syncOriginalAttribute('notification_settings');
    }
}
