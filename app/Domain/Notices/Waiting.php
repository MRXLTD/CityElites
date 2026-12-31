<?php

namespace App\Domain\Notices;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use App\Domain\Collaboration\Status;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What waits for a member, on top of the Notifications until it is done (user
 * decision 2026-12-30): the bookings behind the number on Bookings
 * (`Collaboration::scopeWaitingFor()`), so the two never disagree. The words are
 * here alone: the apps show them as they are.
 */
final class Waiting
{
    /** kind => the updates that say the same; they are left out of Earlier while it waits. */
    private const SAYS_THE_SAME = [
        'request' => ['v2_requested', 'v2_answer_reminder', 'v2_promoted'],
        'visit' => ['v2_arrival_asked', 'v2_reminder', 'v2_today'],
        'date' => ['v2_reschedule_requested'],
        'content' => ['v2_delivered'],
        'overdue' => ['v2_delivery_overdue'],
        'deliver' => ['v2_checked_in', 'v2_delivery_reminder', 'v2_changes_requested', 'v2_delivery_extended'],
        'terms' => ['v2_terms_proposed'],
        'address' => ['v2_confirmed', 'v2_gift_address_reminder'],
        'send' => ['v2_gift_address', 'v2_gift_send_reminder'],
    ];

    /** @param Collection<int, Collaboration> $bookings */
    private function __construct(private readonly User $user, private readonly Collection $bookings) {}

    /** @param User $user the member, or the brand somebody works for */
    public static function for(User $user): self
    {
        $brand = $user->account_type === 'brand';
        $profile = $brand ? $user->brandProfile : $user->influencerProfile;
        $bookings = $profile === null ? new Collection : Collaboration::query()
            ->where($brand ? 'brand_profile_id' : 'influencer_profile_id', $profile->id)->waitingFor($user)
            ->with('offer', 'brand.user', 'influencer.user', 'slot', 'proposedSlot')->latest('updated_at')->latest('id')->limit(50)->get()->toBase();

        return new self($user, $bookings);
    }

    /**
     * @param  Collection<int, AppNotification>  $unread  the member's new updates
     * @return list<array{code: string, kind: string, title: string, invitation: string, starts_at: string|null, any_time: bool, button: string, url: string, name: string, image_url: string|null, elite: bool, new: bool}>
     */
    public function rows(Collection $unread): array
    {
        $brand = $this->user->account_type === 'brand';
        $elite = $brand ? Reputation::elite($this->bookings->pluck('influencer_profile_id')) : [];
        $new = $unread->map(fn (AppNotification $n) => self::codeIn($n).':'.$n->type)->flip();

        return $this->bookings->map(function (Collaboration $c) use ($brand, $elite, $new) {
            $kind = self::kind($c, $brand);
            $name = $brand ? (string) ($c->influencer->known_as ?: $c->influencer->user->name) : (string) $c->brand->business_name;
            [$title, $button] = self::words($kind, $name, $brand);
            $slot = $kind === 'date' ? $c->proposedSlot : $c->slot;

            return [
                'code' => (string) $c->code,
                'kind' => $kind,
                'title' => $title,
                'invitation' => (string) $c->offer->displayName(),
                'starts_at' => $slot?->starts_at?->toIso8601String(),
                'any_time' => (bool) $slot?->any_time,
                'button' => $button,
                'url' => ($brand ? '/requests/' : '/bookings/').$c->code,
                'name' => $name,
                'image_url' => $brand ? $c->influencer->profileImageUrl() : $c->brand->profileImageUrl(),
                'elite' => $elite[$c->influencer_profile_id] ?? false,
                'new' => collect(self::SAYS_THE_SAME[$kind])->contains(fn (string $type) => $new->has($c->code.':'.$type)),
            ];
        })->values()->all();
    }

    /**
     * Who stands on a brand's Home (user decision 2026-12-31): whatever waits for
     * the brand, requests first, and behind it the invitations it sent that nobody
     * has answered yet. `word` says in one word what it is about.
     *
     * @return array{waiting: int, sent: int, open: Collection<int, array{booking: Collaboration, kind: string, word: string}>}
     */
    public static function onHome(User $brand, int $limit): array
    {
        $mine = fn () => Collaboration::query()->where('brand_profile_id', $brand->brandProfile?->id);
        $sent = fn () => $mine()->where('status', Status::Requested->value)->where('initiated_by', 'brand');
        $with = ['offer', 'brand', 'influencer.user', 'influencer.socials', 'slot', 'location'];

        $open = $mine()->waitingFor($brand)->with($with)->orderByRaw('case when status = ? then 0 else 1 end', [Status::Requested->value])
            ->highestStatusFirst()->latest('id')->limit($limit)->get()->toBase()->map(fn (Collaboration $c) => self::entry($c, self::kind($c, true)));
        if ($open->count() < $limit) {
            $open = $open->concat($sent()->with($with)->latest('id')->limit($limit - $open->count())->get()->toBase()->map(fn (Collaboration $c) => self::entry($c, 'sent')));
        }

        return ['waiting' => $mine()->waitingFor($brand)->count(), 'sent' => $sent()->count(), 'open' => $open->values()];
    }

    /** @return array{booking: Collaboration, kind: string, word: string} */
    private static function entry(Collaboration $c, string $kind): array
    {
        return ['booking' => $c, 'kind' => $kind, 'word' => match ($kind) {
            'request' => w('Request'),
            'sent' => w('Invited'),
            'content' => w('Content'),
            'overdue' => w('Overdue'),
            'started' => w('Started'),
            'visit' => w('Visit'),
            'date' => w('New date'),
            default => w('Gift'),
        }];
    }

    /** This update only says what stands under Waiting for you. */
    public function covers(AppNotification $update): bool
    {
        $code = self::codeIn($update);
        $c = $code === null ? null : $this->bookings->firstWhere('code', $code);

        return $c !== null && in_array($update->type, self::SAYS_THE_SAME[self::kind($c, $this->user->account_type === 'brand')], true);
    }

    private static function codeIn(AppNotification $update): ?string
    {
        return preg_match('#/(C[A-Z]{4})$#', (string) $update->url, $m) ? $m[1] : null;
    }

    private static function kind(Collaboration $c, bool $brand): string
    {
        return match (true) {
            $c->status === Status::Requested => 'request',
            $c->status === Status::Delivered => 'content',
            $c->status === Status::CheckedIn => $brand ? ($c->deliver_overdue_at === null ? 'started' : 'overdue') : 'deliver',
            $c->awaitsAddress() => 'address',
            $c->awaitsPosting() => 'send',
            $c->arrival_asked_at !== null && ($brand || $c->arrival_asked_creator_at !== null) => 'visit',
            $c->proposed_slot_id !== null && (int) $c->reschedule_by_user_id !== ($brand ? (int) $c->brand->user_id : (int) $c->influencer->user_id) => 'date',
            default => 'terms',
        };
    }

    /** @return array{string, string} what happened, and the button that leads there */
    private static function words(string $kind, string $name, bool $brand): array
    {
        return match ($kind) {
            'request' => $brand ? [w('{name} requests a spot', ['name' => $name]), w('Look at it')] : [w('{name} invites you', ['name' => $name]), w('Look at it')],
            'address' => [w('{name} has a gift for you', ['name' => $name]), w('Give your address')],
            'send' => [w('Send {name} their gift', ['name' => $name]), w('Look at it')],
            'visit' => $brand ? [w('Did {name} come?', ['name' => $name]), w('Answer')] : [w('Were you at {name}?', ['name' => $name]), w('Answer')],
            'date' => [w('{name} proposes another time', ['name' => $name]), w('Look at it')],
            'content' => [w('{name} delivered', ['name' => $name]), w('View delivery')],
            'started' => [w('{name} has started', ['name' => $name]), w('Look at it')],
            'overdue' => [w('{name}’s content is overdue', ['name' => $name]), w('Decide')],
            'deliver' => [w('Your content for {name}', ['name' => $name]), w('Deliver content')],
            default => [w('{name} changed the terms', ['name' => $name]), w('Look at it')],
        };
    }
}
