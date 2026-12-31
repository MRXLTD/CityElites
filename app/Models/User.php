<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

use App\Domain\Membership\MembershipRequest;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use Illuminate\Support\Str;

#[Fillable(['name', 'username', 'email', 'account_type', 'password', 'theme_mode', 'accent_color', 'notification_sound_enabled', 'card_finish', 'card_shimmer', 'discover_view', 'language'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** Accent swatches (App Settings). lime is the Rawtracks default; the rest are the original iOS set. */
    /** Member card finishes and shimmers: names match clients/packages/tokens/src/cardFinishes.ts. */
    public const CARD_FINISHES = ['standard', 'rose', 'desert', 'glacier', 'emerald', 'bordeaux', 'sapphire', 'black', 'gold', 'platinum'];

    /** In the order statuses unlock them (CardStyle). */
    public const CARD_SHIMMERS = ['matte', 'sheen', 'holo', 'glitter'];

    /** Patterns of the card number's first block: 1 and 2 stand for two different random digits. */
    public const CARD_NUMBER_PATTERNS = ['1212', '1111', '1122', '2211', '2121'];

    /**
     * 8 digits, shown as two blocks of four (user decision 2026-12-18): the
     * first block is two random digits in a random pattern (1212, 1111, 1122,
     * 2211, 2121; never starting with 0 or 2), then three random digits and a Luhn
     * check digit, so a mistyped number is caught at once.
     */
    public static function newCardNumber(): string
    {
        $pattern = self::CARD_NUMBER_PATTERNS[random_int(0, count(self::CARD_NUMBER_PATTERNS) - 1)];
        do {
            $one = random_int(0, 9);
            $two = random_int(0, 9);
            $first = strtr($pattern, ['1' => (string) $one, '2' => (string) $two]);
        } while ($one === $two || in_array($first[0], ['0', '2'], true));
        $n = $first.random_int(0, 9).random_int(0, 9).random_int(0, 9);

        return $n.self::luhnDigit($n);
    }

    /** True for a well-formed card number (pattern and check digit). */
    public static function isCardNumber(string $n): bool
    {
        if (! preg_match('/^[13-9]\d{7}$/', $n)) {
            return false;
        }
        [$a, $b, $c, $d] = str_split(substr($n, 0, 4));
        $ok = ($a === $b && $b === $c && $c === $d)       // 1111
            || ($a !== $b && $c === $a && $d === $b)       // 1212, 2121
            || ($a === $b && $c !== $a && $c === $d);      // 1122, 2211

        return $ok && self::luhnDigit(substr($n, 0, 7)) === $n[7];
    }

    /** The Luhn check digit for a string of digits. */
    public static function luhnDigit(string $digits): string
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $d) {
            $d = (int) $d;
            if ($i % 2 === 0) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    /** The member card's number, assigned on first use and kept for good. */
    public function cardNumber(): string
    {
        while ($this->card_number === null) {
            $n = self::newCardNumber();
            if (self::cardNumberIsFree($n)) {
                $this->forceFill(['card_number' => $n])->save();
            }
        }

        return (string) $this->card_number;
    }

    /** Never a number in use or one a cancelled card had (user decision 2026-12-18). */
    public static function cardNumberIsFree(string $n): bool
    {
        return ! self::query()->where('card_number', $n)->exists() && ! CancelledCard::query()->where('card_number', $n)->exists();
    }

    /** Nobody has it, and nobody had it when their card was cancelled: links to them never lead to somebody else (user decision 2026-12-31). */
    public static function usernameIsFree(string $username, ?int $except = null): bool
    {
        return ! self::query()->where('username', $username)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists() && ! CancelledCard::hadUsername($username);
    }

    public const ACCENT_COLORS = ['lime', 'blue', 'purple', 'pink', 'red', 'orange', 'yellow', 'green', 'teal', 'indigo', 'champagne', 'gray'];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;
    use \App\Models\Concerns\HasPublicCode;

    /** B brand, A admin, M creator (member), P a person who only works for brands. */
    public function publicCodePrefix(): string
    {
        return match ($this->account_type) {
            'brand' => 'B',
            'admin' => 'A',
            'team' => 'P',
            default => 'M',
        };
    }

    protected static function booted(): void
    {
        // The buttons of emails they already have log nobody in once the password or the address is another.
        static::updated(function (User $user) {
            if ($user->wasChanged(['password', 'email'])) {
                app(\App\Domain\Identity\EmailLogins::class)->end($user);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'datetime',
            'paused_at' => 'datetime',
            'resumed_at' => 'datetime',
            'greet_at' => 'datetime',
            'pause_warned_at' => 'datetime',
            'card_activated_at' => 'datetime',
            'username_selected_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            // {kind: {email, push}}, only what was ever switched (NoticeKind).
            'notification_settings' => 'array',
            'digest_sent_at' => 'datetime',
            'guests_see_profile' => 'boolean',
            'setup_done' => 'array',
            'setup_completed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password_set_at' => 'datetime',
        ];
    }

    /** iPhones that take push notifications. */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** Codes sent to confirm a new email address. */
    public function emailChangeOtps(): HasMany
    {
        return $this->hasMany(EmailChangeOtp::class);
    }

    /**
     * Influencer profile belonging to this user.
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** How the member is named to others: a brand's business, a creator's "known as" or name. */
    public function displayName(): string
    {
        return match ($this->account_type) {
            'brand' => (string) ($this->brandProfile?->business_name ?: $this->name),
            'influencer' => (string) ($this->influencerProfile?->known_as ?: $this->name),
            default => (string) $this->name,
        };
    }

    /** The brands this login works for (Domain\Team). */
    public function seats(): HasMany
    {
        return $this->hasMany(\App\Domain\Team\TeamMember::class);
    }

    /** A brand, or somebody who works for one (`team`: a login that isn't a brand itself, Domain\Team). */
    public function isBrandSide(): bool
    {
        return in_array($this->account_type, ['brand', 'team'], true);
    }

    /**
     * Who gets what we write to this account by email: itself, or for a brand
     * without a login of its own the person who opened it.
     */
    public function mailbox(): ?self
    {
        return match (true) {
            filled($this->email) => $this,
            $this->brandProfile !== null => \App\Domain\Team\Team::main($this->brandProfile),
            default => null,
        };
    }

    /** "Creator", "Brand", "Team member" or "Admin". */
    public function typeLabel(): string
    {
        return match ($this->account_type) {
            'influencer' => w('Creator'),
            'team' => w('Team member'),
            default => ucfirst((string) $this->account_type),
        };
    }

    /** The member's current profile photo, if any. */
    public function profileImageUrl(): ?string
    {
        return match ($this->account_type) {
            'brand' => $this->brandProfile?->profileImageUrl(),
            'influencer' => $this->influencerProfile?->profileImageUrl(),
            default => null,
        };
    }

    public function influencerProfile(): HasOne
    {
        return $this->hasOne(InfluencerProfile::class);
    }

    /** What they last asked us with. */
    public function membershipRequest(): ?MembershipRequest
    {
        return MembershipRequest::query()->where('user_id', $this->id)->latest('id')->first();
    }

    /**
     * Brand profile belonging to this user.
     */
    public function brandProfile(): HasOne
    {
        return $this->hasOne(BrandProfile::class);
    }

    /**
     * In-app notification banners/chimes this account has received —
     * see the AppNotification model and NotificationController::poll().
     * Named appNotifications, not notifications — that name is already
     * the Notifiable trait's own relation (used above), pointing at
     * Laravel's unrelated built-in DatabaseNotification schema.
     */
    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    /**
     * Set only via Admin\UserController::suspend() — deliberately kept
     * out of $fillable (same "too sensitive for mass assignment"
     * precedent as account_status, see CLAUDE.md's Testing convention
     * gotcha) so it can only ever change through that one deliberate
     * admin action, never incidentally via a generic ->update([...]).
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * On the website and in the app: members only, admins have a login of their own
     * at /admin (user decision 2026-12-31). A suspended member still gets codes, sets a
     * new password and logs in: they then only see that they are suspended (user
     * decision 2026-12-25, EnsureNotSuspended).
     */
    public function mayLogIn(): bool
    {
        return $this->account_type !== 'admin';
    }

    /** What a suspended member reads: never "suspended", which is the admin's word (user decision 2026-12-25). */
    public function suspendedMessage(): string
    {
        return match ($this->account_type) {
            'influencer' => w('Your card has been deactivated.'),
            'brand' => w('Your membership has been deactivated.'),
            default => w('Your account has been deactivated.'),
        };
    }

    /** Members log in with an emailed code; a password is theirs to choose (never the random one an account starts with). */
    public function hasPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    /** Back from a pause and not greeted yet: the app welcomes them once, within a day. */
    public function isBackFromPause(): bool
    {
        return $this->resumed_at !== null && $this->resumed_at->isAfter(now()->subDay());
    }

    /** Email addresses are matched whatever their capitals (phones capitalise the first letter). */
    public static function findByEmail(string $email): ?self
    {
        $email = trim($email);

        return self::query()->where('email', $email)->first()
            ?? self::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->orderBy('id')->first();
    }

    /**
     * Ends every sign-in of this account: app tokens, web sessions and the
     * remember-me cookie. After suspending, deleting or setting a new password.
     */
    public function signOutEverywhere(?string $exceptSessionId = null, ?int $exceptTokenId = null): void
    {
        app(\App\Domain\Identity\EmailLogins::class)->end($this);
        $this->tokens()->when($exceptTokenId, fn ($q) => $q->whereKeyNot($exceptTokenId))->delete();
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))->delete();
        }
    }

    /** Password resets use our own email: a code and a link (Domain\Identity\ResetCodes). */
    public function sendPasswordResetNotification($token): void
    {
        app(\App\Domain\Identity\ResetCodes::class)->mail($this, (string) $token);
    }

    /** owner, manager or support (Support\AdminRoles). Admins from before roles are owners. */
    public function adminRole(): string
    {
        return $this->admin_role ?? 'owner';
    }

    /** Admins may ask for a second step when they sign in (Admin\SecurityController). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function clearTwoFactor(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /** Reviewed by an admin: what every member feature needs. */
    public function isApproved(): bool
    {
        return (int) $this->account_status >= 2;
    }

    /**
     * Every top-level single-segment path this app routes on — a
     * generated username can never collide with one of these, since
     * profile pages live at the bare /{username} (no /u/ or @ prefix,
     * per explicit decision to keep @ reserved for a future mentions/
     * tagging feature instead). Laravel matches routes in registration
     * order, and /{username} is deliberately the LAST route registered
     * (see routes/web.php) so every one of these wins on its own — but
     * that only protects paths that already exist as routes; nothing
     * stops a real person being named e.g. "Login" or "Discover" and
     * generating a colliding slug, so this list is the actual guard.
     * Keep it in sync with routes/web.php's own top-level single-segment
     * paths whenever one is added or removed.
     */
    private const RESERVED_USERNAMES = [
        'dashboard', 'discover', 'campaigns', 'applications', 'offers',
        'chats', 'visits', 'menu', 'profile', 'brand', 'influencer', 'influencers',
        'locations', 'preferences', 'verification', 'storage', 'user',
        'passkeys', 'login', 'register', 'logout', 'forgot-password',
        'reset-password', 'password', 'account', 'app-settings', 'onboarding', 'admin', 'notifications',
        'push', 'app', 'app-sandbox', 'gfx', 'vendor', 'manifest', 'push-sw', 'api', 'join', 'access', 'welcome', 'activate', 'bookings', 'inbox', 'invitations', 'requests', 'scan', 'house', 'me', 'members', 'activity', 'settings', 'gallery', 'classic', 'explore', 'card', 'club', 'docs', 'sanctum', 'up', 'manifest.webmanifest', 'how-it-works', 'download', 'about', 'about-us', 'contact', 'terms', 'privacy', 'emails', 'team', 'brands', 'plans', 'stripe', 'share', 'connect', 'past', 'open',
    ];

    /**
     * Exposes RESERVED_USERNAMES for Admin\UserController's own username
     * edit validation (Rule::notIn()) — reuses the same list rather than
     * duplicating it, so a route added to that list is automatically
     * respected there too.
     */
    public static function reservedUsernames(): array
    {
        return self::RESERVED_USERNAMES;
    }

    /**
     * Backs /{username} — one shared namespace across both account types
     * (see the add_username_to_users_table migration for the one-time
     * backfill this mirrors). Called from CreateNewUser::create() with
     * the business name for a new brand account or the person's own name
     * for an influencer, since business_name isn't its own column on
     * users — the result is a throwaway placeholder now, immediately
     * overwritten by UsernameOnboardingController::update() the moment
     * the user chooses their own. Also still used directly by
     * Admin\UserController and database/factories/UserFactory.php.
     */
    public static function generateUsernameFrom(string $base): string
    {
        $slug = Str::slug($base) ?: 'user';
        $username = $slug;
        $suffix = 2;

        while (
            in_array($username, self::RESERVED_USERNAMES, true)
            || ! self::usernameIsFree($username)
        ) {
            $username = $slug.'-'.$suffix;
            $suffix++;
        }

        return $username;
    }
}