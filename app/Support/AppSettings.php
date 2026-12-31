<?php

namespace App\Support;

/**
 * What Admin → Settings knows about the `.env` keys: the rules an admin is
 * meant to change (in words, even while `.env` has no line for them and the
 * default applies), where each one stands, and the keys nothing reads any more.
 */
final class AppSettings
{
    /**
     * key => [label, help, type, default (as written in .env), min (of a number; 1 when not given)].
     *
     * @var array<string, array{label: string, help: string, type: string, default: string, min?: int}>
     */
    public const RULES = [
        'DESCRIPTION_MIN_LENGTH' => ['label' => 'Shortest description (characters)', 'help' => 'For descriptions, briefs and rewards.', 'type' => 'int', 'default' => '30'],
        'DESCRIPTION_MAX_LENGTH' => ['label' => 'Longest description (characters)', 'help' => 'For descriptions and briefs (a reward may have 1,000).', 'type' => 'int', 'default' => '500'],
        'EARLY_ACCESS_CITY_ELITE' => ['label' => 'City Elite see new invitations (hours before everyone else)', 'help' => 'Everyone else sees an invitation this many hours after it was published, or two days before its first date if that is sooner. 0 in all three: everybody at once.', 'type' => 'int', 'default' => '24', 'min' => 0],
        'EARLY_ACCESS_CLUB' => ['label' => 'Club members see them (hours before everyone else)', 'help' => 'Not more than City Elite.', 'type' => 'int', 'default' => '12', 'min' => 0],
        'EARLY_ACCESS_INSIDER' => ['label' => 'Insiders see them (hours before everyone else)', 'help' => 'Not more than Club.', 'type' => 'int', 'default' => '6', 'min' => 0],
        'COLLAB_AUTO_RELEASE_DAYS' => ['label' => 'Silence approves after (days)', 'help' => 'A delivery the brand never answers completes by itself.', 'type' => 'int', 'default' => '7'],
        'JOIN_COUNTRIES' => ['label' => 'Countries people can join from', 'help' => 'Two-letter codes, comma-separated, in the order the form lists them: LV,EE,LT,FI. Empty: every country.', 'type' => 'text', 'default' => 'LV,EE,LT,FI'],
        'ASK_AGAIN_MONTHS' => ['label' => 'A declined applicant may ask again after (months)', 'help' => 'The declined page names the date, and they are told once when it has come. 0: at once.', 'type' => 'int', 'default' => '3', 'min' => 0],
        'SOCIALS_ENABLED' => ['label' => 'Follower crawler', 'help' => 'Counts followers on public pages, daily and after a handle changes.', 'type' => 'bool', 'default' => 'true'],
        'SOCIALS_PROXY_PLATFORMS' => ['label' => 'Platforms crawled through the proxy', 'help' => 'Comma-separated: instagram,x. Empty turns those two off.', 'type' => 'text', 'default' => 'instagram,x'],
        'SEVERAL_BRANDS' => ['label' => 'Several brands with one login', 'help' => 'Brands can open another brand and change between them (Your brands), and somebody can be in the teams of several. Off: one login, one brand.', 'type' => 'bool', 'default' => 'false'],
        'APP_STORE_URL' => ['label' => 'App Store link', 'help' => 'Where the Download page\'s App Store button leads. Empty: it says the app is coming.', 'type' => 'url', 'default' => ''],
        'GOOGLE_PLAY_URL' => ['label' => 'Google Play link', 'help' => 'The same for the Google Play button.', 'type' => 'url', 'default' => ''],
        'STRIPE_TAX' => ['label' => 'Stripe works out VAT', 'help' => 'Set up Stripe Tax in the account first, or nobody can pay. Prices stay the same: the invoice then says how much of them is VAT.', 'type' => 'bool', 'default' => 'false'],
    ];

    /**
     * The page's tabs (user decision 2026-12-30). Whatever else is in `.env` stands under Server.
     *
     * @var array<string, array{title: string, about: string, keys: list<string>}>
     */
    public const TABS = [
        'app' => ['title' => 'The app', 'about' => 'Its name, where to reach us, and the stores.', 'keys' => ['APP_NAME', 'SUPPORT_EMAIL', 'APP_STORE_URL', 'GOOGLE_PLAY_URL', 'IOS_URL_SCHEMES']],
        'club' => ['title' => 'Club rules', 'about' => 'Who can join, who sees new invitations first, and what a text needs.', 'keys' => ['JOIN_COUNTRIES', 'ASK_AGAIN_MONTHS', 'EARLY_ACCESS_CITY_ELITE', 'EARLY_ACCESS_CLUB', 'EARLY_ACCESS_INSIDER', 'COLLAB_AUTO_RELEASE_DAYS', 'DESCRIPTION_MIN_LENGTH', 'DESCRIPTION_MAX_LENGTH', 'SEVERAL_BRANDS']],
        'followers' => ['title' => 'Follower counts', 'about' => 'How followers are counted on public pages.', 'keys' => ['SOCIALS_ENABLED', 'SOCIALS_BRIGHTDATA_API_KEY', 'SOCIALS_BRIGHTDATA_PLATFORMS', 'SOCIALS_BRIGHTDATA_FRESH_HOURS', 'SOCIALS_PROXY_PLATFORMS', 'SOCIALS_PROXY_URL', 'SOCIALS_WEBSHARE_USERNAME', 'SOCIALS_WEBSHARE_PASSWORD', 'SOCIALS_WEBSHARE_COUNTRY']],
        'email' => ['title' => 'Email', 'about' => 'The mailbox our emails leave from. Send yourself a test under Health.', 'keys' => ['MAIL_FROM_NAME', 'MAIL_FROM_ADDRESS', 'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_SCHEME', 'MAIL_USERNAME', 'MAIL_PASSWORD']],
        'push' => ['title' => 'Push', 'about' => 'Notifications on phones and computers.', 'keys' => ['APNS_KEY', 'APNS_KEY_ID', 'APNS_TEAM_ID', 'APNS_BUNDLE_ID', 'VAPID_PUBLIC_KEY', 'VAPID_PRIVATE_KEY', 'VAPID_SUBJECT']],
        'services' => ['title' => 'Services', 'about' => 'Address search, translations and payments.', 'keys' => ['LOCATIONIQ_KEY', 'GOOGLE_TRANSLATE_KEY', 'STRIPE_TAX', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET']],
    ];

    /** What the keys that are no rules are called. */
    private const LABELS = [
        'APP_NAME' => 'Name of the app', 'SUPPORT_EMAIL' => 'Support address', 'IOS_URL_SCHEMES' => 'Links that open the iPhone app',
        'SOCIALS_BRIGHTDATA_API_KEY' => 'Bright Data key', 'SOCIALS_BRIGHTDATA_PLATFORMS' => 'Platforms counted through Bright Data', 'SOCIALS_BRIGHTDATA_FRESH_HOURS' => 'A count is used again for (hours)',
        'SOCIALS_PROXY_URL' => 'Address of the proxy', 'SOCIALS_WEBSHARE_USERNAME' => 'Webshare user', 'SOCIALS_WEBSHARE_PASSWORD' => 'Webshare password', 'SOCIALS_WEBSHARE_COUNTRY' => 'Webshare country',
        'MAIL_FROM_NAME' => 'Sender’s name', 'MAIL_FROM_ADDRESS' => 'Sender’s address', 'MAIL_MAILER' => 'Sent by', 'MAIL_HOST' => 'Mail server', 'MAIL_PORT' => 'Port', 'MAIL_SCHEME' => 'Encryption', 'MAIL_USERNAME' => 'User', 'MAIL_PASSWORD' => 'Password',
        'APNS_KEY' => 'Apple’s key', 'APNS_KEY_ID' => 'Id of the key', 'APNS_TEAM_ID' => 'Team id', 'APNS_BUNDLE_ID' => 'Bundle id', 'VAPID_PUBLIC_KEY' => 'Web push: public key', 'VAPID_PRIVATE_KEY' => 'Web push: private key', 'VAPID_SUBJECT' => 'Web push: contact',
        'LOCATIONIQ_KEY' => 'LocationIQ key', 'GOOGLE_TRANSLATE_KEY' => 'Google Translate key', 'STRIPE_SECRET' => 'Stripe: secret key', 'STRIPE_WEBHOOK_SECRET' => 'Stripe: secret of its messages',
    ];

    /** Keys nothing in the app reads: not shown, whatever an old `.env` still says. */
    public const UNUSED = ['VITE_APP_NAME', 'MAIL_ENCRYPTION', 'APP_THEME_COLOR', 'APP_FONT_HEADING', 'APP_FONT_BODY', 'LEGACY_UI', 'BRAND_STATUSES', 'MEMBERSHIP_OPEN_REGISTRATION', 'MEMBERSHIP_INVITE_DAYS', 'MIN_FOLLOWER_THRESHOLD', 'APP_FAKER_LOCALE', 'APP_MAINTENANCE_DRIVER', 'BROADCAST_CONNECTION', 'MEMCACHED_HOST', 'REDIS_CLIENT', 'REDIS_HOST', 'REDIS_PASSWORD', 'REDIS_PORT', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_DEFAULT_REGION', 'AWS_BUCKET', 'AWS_USE_PATH_STYLE_ENDPOINT'];

    public static function label(string $key): ?string
    {
        return self::RULES[$key]['label'] ?? self::LABELS[$key] ?? null;
    }

    /** Whether it has a place of its own on the page. */
    public static function isNamed(string $key): bool
    {
        return in_array($key, array_merge(...array_column(self::TABS, 'keys')), true);
    }

    /** Heading of a block of `.env` keys, from its first key's prefix. */
    private const TITLES = [
        'APP' => 'App', 'LOG' => 'Logging', 'DB' => 'Database', 'SESSION' => 'Sessions', 'MAIL' => 'Email', 
        
        'CACHE' => 'Cache', 'BCRYPT' => 'Password hashing', 'FILESYSTEM' => 'Drivers',
    ];

    public static function title(string $firstKey): string
    {
        return match (true) {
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
            $key === 'IOS_URL_SCHEMES' => 'With it the button in an email’s page opens the app.',
            $key === 'SUPPORT_EMAIL' => 'Shown to members and visitors; answers from the inbox leave from the sender’s address.',
            $key === 'SOCIALS_BRIGHTDATA_API_KEY' => 'Counts Instagram and X. Paid for each count.',
            $key === 'LOCATIONIQ_KEY' => 'Without it brands find no addresses.',
            $key === 'GOOGLE_TRANSLATE_KEY' => 'From Google Cloud, with the Cloud Translation API switched on. With it the button beside a translation fills the field; without it Google Translate opens in a new tab.',
            default => null,
        };
    }
}
