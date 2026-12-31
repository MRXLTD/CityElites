<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\Collaboration;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\User;
use App\Support\AdminRoles;
use App\Support\AppSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The search of the top bar (Ctrl K): members, invitations and bookings by name or code; pages are there already. */
class SearchController extends Controller
{
    private const EACH = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $code = strtoupper(ltrim($q, '@#'));
        $person = fn (Builder $u) => $u->where(fn (Builder $w) => $w->where('users.name', 'ilike', $like)->orWhere('users.username', 'ilike', ltrim($like, '@'))->orWhere('users.email', 'ilike', $like)
            ->orWhere('users.code', $code)->orWhere('users.card_number', preg_replace('/\s+/', '', $q))
            ->orWhereHas('brandProfile', fn (Builder $b) => $b->where('business_name', 'ilike', $like))
            ->orWhereHas('influencerProfile', fn (Builder $i) => $i->where('known_as', 'ilike', $like)));

        $members = $person(User::query()->with('brandProfile', 'influencerProfile'))->orderByDesc('id')->limit(self::EACH)->get()->map(fn (User $u) => [
            'group' => ['brand' => 'Brand', 'influencer' => 'Creator', 'team' => 'Team', 'admin' => 'Admin'][$u->account_type] ?? 'Member',
            'icon' => $u->account_type === 'brand' ? 'building-store' : 'user',
            'title' => $u->displayName(), 'detail' => trim(($u->username ? '@'.$u->username.' · ' : '').$u->email, ' ·'), 'url' => route('admin.users.edit', $u),
        ]);
        $invitations = Offer::query()->with('brandProfile')->where(fn (Builder $w) => $w->where('code', $code)->orWhere('name', 'ilike', $like))->latest('id')->limit(self::EACH)->get()->map(fn (Offer $o) => [
            'group' => 'Invitation', 'icon' => 'mail-opened', 'title' => $o->displayName(), 'detail' => trim($o->code.' · '.$o->brandProfile?->business_name, ' ·'), 'url' => route('admin.invitations.edit', $o),
        ]);
        $bookings = Collaboration::query()->with('offer')->where('code', $code)->limit(self::EACH)->get()->map(fn (Collaboration $c) => [
            'group' => 'Booking', 'icon' => 'calendar-event', 'title' => $c->offer?->displayName() ?? $c->code, 'detail' => $c->code.' · '.$c->status->label(), 'url' => route('admin.collaborations.show', $c),
        ]);

        return response()->json($members->concat($invitations)->concat($bookings)->values());
    }

    /**
     * Every page of the menu, and every setting by its name, for the search to know without asking.
     *
     * @param  array<string, list<array<string, mixed>>>  $menu
     * @return list<array<string, string>>
     */
    public static function pages(array $menu, User $admin): array
    {
        $pages = [];
        foreach ($menu as $group => $entries) {
            foreach ($entries as $e) {
                foreach ($e['tabs'] as $t) {
                    $pages[] = ['title' => $t['title'], 'group' => count($e['tabs']) > 1 && $t['title'] !== $e['title'] ? $e['title'] : $group, 'icon' => $e['icon'], 'url' => $t['url']];
                }
            }
        }
        if (AdminRoles::allows($admin, 'admin.settings.index')) {
            foreach (AppSettings::TABS as $key => $tab) {
                foreach ($tab['keys'] as $name) {
                    if ($rule = AppSettings::RULES[$name] ?? null) {
                        $pages[] = ['title' => $rule['label'], 'group' => 'Settings', 'icon' => 'settings', 'detail' => $tab['title'], 'url' => route('admin.settings.index').'#'.$key];
                    }
                }
            }
        }
        $pages[] = ['title' => 'Your account', 'group' => 'You', 'icon' => 'shield-lock', 'url' => route('admin.security.index')];

        return $pages;
    }
}
