<?php

namespace App\Support;

/**
 * What Admin → Settings knows about the `.env` keys: the rules an admin is
 * meant to change (shown first, in words, even while `.env` has no line for
 * them and the default applies), and the keys nothing reads any more.
 */
final class AppSettings
{
    /**
     * key => [label, help, type, default (as written in .env)].
     *
     * @var array<string, array{label: string, help: string, type: string, default: string}>
     */
    public const RULES = [
        'MEMBERSHIP_OPEN_REGISTRATION' => ['label' => 'Open registration', 'help' => 'The retired sign-up form. Off: the only way in is a request to join.', 'type' => 'bool', 'default' => 'true'],
        'MEMBERSHIP_INVITE_DAYS' => ['label' => 'Approval link lasts (days)', 'help' => 'How long an approved applicant has to choose a password.', 'type' => 'int', 'default' => '14'],
        'MIN_FOLLOWER_THRESHOLD' => ['label' => 'Lowest minimum followers', 'help' => 'No invitation can ask for fewer.', 'type' => 'int', 'default' => '2000'],
        'DESCRIPTION_MIN_LENGTH' => ['label' => 'Shortest description (characters)', 'help' => 'For descriptions, briefs and rewards.', 'type' => 'int', 'default' => '30'],
        'DESCRIPTION_MAX_LENGTH' => ['label' => 'Longest description (characters)', 'help' => 'For descriptions and briefs (a reward may have 1,000).', 'type' => 'int', 'default' => '500'],
        'EARLY_ACCESS_CITY_ELITE' => ['label' => 'City Elite see new invitations (hours before everyone else)', 'help' => 'Everyone else sees an invitation this many hours after it was published, or two days before its first date if that is sooner. 0 in all three: everybody at once.', 'type' => 'int', 'default' => '24'],
        'EARLY_ACCESS_CLUB' => ['label' => 'Club members see them (hours before everyone else)', 'help' => 'Not more than City Elite.', 'type' => 'int', 'default' => '12'],
        'EARLY_ACCESS_INSIDER' => ['label' => 'Insiders see them (hours before everyone else)', 'help' => 'Not more than Club.', 'type' => 'int', 'default' => '6'],
        'COLLAB_AUTO_RELEASE_DAYS' => ['label' => 'Silence approves after (days)', 'help' => 'A delivery the brand never answers completes by itself.', 'type' => 'int', 'default' => '7'],
        'BRAND_STATUSES' => ['label' => 'Brand statuses', 'help' => 'Off: no brand shows a status and Brand levels are hidden here. Creators keep theirs.', 'type' => 'bool', 'default' => 'false'],
        'SOCIALS_ENABLED' => ['label' => 'Follower crawler', 'help' => 'Counts followers on public pages, daily and after a handle changes.', 'type' => 'bool', 'default' => 'true'],
        'SOCIALS_PROXY_PLATFORMS' => ['label' => 'Platforms crawled through the proxy', 'help' => 'Comma-separated: instagram,x. Empty turns those two off.', 'type' => 'text', 'default' => 'instagram,x'],
        'APP_STORE_URL' => ['label' => 'App Store link', 'help' => 'Where the Download page\'s App Store button leads. Empty: it says the app is coming.', 'type' => 'url', 'default' => ''],
        'GOOGLE_PLAY_URL' => ['label' => 'Google Play link', 'help' => 'The same for the Google Play button.', 'type' => 'url', 'default' => ''],
    ];

    /** Keys in `.env` that nothing in the app reads. */
    public const UNUSED = ['VITE_APP_NAME', 'MAIL_ENCRYPTION'];

    /** Keys only the retired screens read (the sandbox still serves them). */
    public const LEGACY_ONLY = ['APP_THEME_COLOR', 'APP_FONT_HEADING', 'APP_FONT_BODY'];

    /** Heading of a block of `.env` keys, from its first key's prefix. */
    private const TITLES = [
        'APP' => 'App', 'LOG' => 'Logging', 'DB' => 'Database', 'SESSION' => 'Sessions', 'MAIL' => 'Email', 'REDIS' => 'Redis', 'AWS' => 'Amazon storage',
        'STRIPE' => 'Payments (Stripe)', 'VAPID' => 'Web push', 'APNS' => 'iPhone push (Apple)', 'SOCIALS' => 'Follower crawler', 'LOCATIONIQ' => 'Address search (LocationIQ)', 'MIN' => 'Invitation rules', 'DESCRIPTION' => 'Text lengths',
        'CACHE' => 'Cache', 'BCRYPT' => 'Password hashing', 'BROADCAST' => 'Drivers', 'MEMCACHED' => 'Memcached', 'VITE' => 'Build', 'MEMBERSHIP' => 'Membership', 'COLLAB' => 'Bookings',
    ];

    public static function title(string $firstKey): string
    {
        return match (true) {
            str_starts_with($firstKey, 'APP_FONT') => 'Fonts (retired screens)',
            str_starts_with($firstKey, 'APP_MAINTENANCE') => 'Maintenance mode',
            default => self::TITLES[explode('_', $firstKey)[0]] ?? 'General',
        };
    }

    /** A short warning or remark shown under a key, if any. */
    public static function note(string $key): ?string
    {
        return match (true) {
            $key === 'APP_KEY' || str_starts_with($key, 'SESSION_') && $key !== 'SESSION_LIFETIME' => 'Changing this signs every member out, you included.',
            str_starts_with($key, 'VAPID_') && $key !== 'VAPID_SUBJECT' => 'Changing this ends every device\'s push notifications.',
            $key === 'APNS_KEY' => 'The text of the .p8 file from the Apple Developer account, on one line, with \\n for its line breaks. iPhones get push once all four are filled in.',
            $key === 'APNS_KEY_ID' => 'The ten characters in the .p8 file\'s name.',
            $key === 'APNS_TEAM_ID' => 'Apple Developer account, Membership details.',
            $key === 'APNS_BUNDLE_ID' => 'The app\'s own id, as in its App Store listing.',
            in_array($key, ['STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET'], true) => 'Connect Stripe under Plans: that fills in both and sets everything up there.',
            $key === 'STRIPE_TAX' => 'true: Stripe adds VAT by itself. Set up Stripe Tax in the account first, or nobody can pay.',
            in_array($key, self::UNUSED, true) => 'Nothing in the app reads this.',
            in_array($key, self::LEGACY_ONLY, true) => 'Only the retired screens read this.',
            default => null,
        };
    }
}
