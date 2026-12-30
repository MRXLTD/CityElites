<?php

namespace App\Domain\Team;

use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Who is signed in, and for whom they act. A creator and an admin act for
 * themselves. A brand's people act for the brand: from ActForBrand on,
 * `$request->user()` is the brand's own account, so everything about bookings,
 * invitations and conversations works as if there were one login; the person
 * stays in `login` (their email, password, devices, appearance, updates and
 * support requests).
 */
final class Acting
{
    private function __construct(
        /** The person signed in. */
        public readonly User $login,
        /** Whose account this is about: the brand's, or the same as `login`. */
        public readonly User $account,
        /** The person's place in the brand's team. */
        public readonly ?TeamMember $seat = null,
    ) {}

    /** For this request; worked out once. `$user` may be the login or the account, also a fresh copy of either. */
    public static function for(User $user): self
    {
        $now = self::now();

        return match (true) {
            $now === null => self::begin($user),
            $user->is($now->account) => self::remember(new self($user->is($now->login) ? $user : $now->login, $user, $now->seat)),
            $user->is($now->login) => self::remember(new self($user, $now->account, $now->seat)),
            default => self::begin($user),
        };
    }

    /**
     * Chooses the brand: the one asked for, else the one the login used last,
     * else its own. An unknown code counts as none (the caller compares).
     */
    public static function begin(User $login, ?string $code = null): self
    {
        $seats = self::seats($login);
        $code ??= strtoupper((string) request()->header('X-Brand'));
        $seat = $seats->first(fn (TeamMember $s) => $code !== '' && $s->brand->user->code === $code)
            ?? self::usual($login, $seats);

        return self::as($login, $seat);
    }

    public static function as(User $login, ?TeamMember $seat): self
    {
        $account = $seat === null || $seat->brand->user->is($login) ? $login : $seat->brand->user;
        if ($seat !== null) {
            $account->setRelation('brandProfile', $seat->brand);
        }

        return self::remember(new self($login, $account, $seat));
    }

    /**
     * While one login is for one brand (`membership.several_brands`), whoever has
     * several works for the one used last, and the others wait untouched.
     *
     * @return Collection<int, TeamMember> every brand this login works for, its own first
     */
    public static function seats(User $login): Collection
    {
        if (! $login->isBrandSide()) {
            return collect();
        }

        $seats = TeamMember::query()->where('user_id', $login->id)->with('brand.user')->orderByDesc('main')->orderBy('id')->get()
            ->filter(fn (TeamMember $s) => $s->brand?->user !== null)->values();

        return config('membership.several_brands') || $seats->count() < 2 ? $seats : collect([self::usual($login, $seats)]);
    }

    /**
     * The brand a login begins with: the one used last. A paused one only comes back when somebody means it.
     *
     * @param  Collection<int, TeamMember>  $seats
     */
    private static function usual(User $login, Collection $seats): ?TeamMember
    {
        return $seats->firstWhere('brand_profile_id', $login->current_brand_id)
            ?? $seats->first(fn (TeamMember $s) => $s->brand->user->paused_at === null)
            ?? $seats->first();
    }

    /** Whoever works for several brands has to hear which one something is about. */
    public static function hasSeveral(User $login): bool
    {
        return self::seats($login)->count() > 1;
    }

    public static function now(): ?self
    {
        $now = request()->attributes->get(self::class);

        return $now instanceof self ? $now : null;
    }

    /** The person behind the request, whoever they act for. */
    public static function login(Request $request): ?User
    {
        return self::now()?->login ?? $request->user();
    }

    /** On a page that is open to guests too: the account of whoever is signed in, if anybody is. */
    public static function viewer(Request $request): ?User
    {
        $user = $request->user('sanctum') ?? $request->user();

        return $user ? self::for($user)->account : null;
    }

    /** The brand they act for. */
    public static function brand(): ?BrandProfile
    {
        return self::now()?->seat?->brand;
    }

    /** Whether they own the brand (or are a creator): what only concerns the membership itself is theirs. */
    public function isMain(): bool
    {
        return $this->seat === null || $this->seat->main;
    }

    /** Whether the brand's profile, team, locations and plan are theirs to change; always true without a team. */
    public function isManager(): bool
    {
        return $this->seat === null || $this->seat->isManager();
    }

    /** The name the team knows this person by; null for a creator or an admin. */
    public static function personName(): ?string
    {
        $now = self::now();

        return $now?->seat === null ? null : (string) $now->login->name;
    }

    private static function remember(self $acting): self
    {
        request()->attributes->set(self::class, $acting);

        return $acting;
    }
}
