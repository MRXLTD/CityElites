<?php

namespace App\Domain\Membership;

use App\Domain\Billing\Currency;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\CollaborationEvent;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\OfferView;
use App\Domain\Identity\About;
use App\Domain\Messaging\CollabMessage;
use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportMessage;
use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamMember;
use App\Domain\Trust\Block;
use App\Domain\Trust\Report;
use App\Models\BrandNiche;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\Offer;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Services\ImageCropService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Everything we keep about a member, for themselves (user decision
 * 2026-12-25): one ZIP with a page to read (index.html), the same as data
 * (data.json) and the files they sent us. What others wrote to them is theirs
 * to read too; other members appear by name only.
 */
final class DataExport
{
    /** @var array<string, string> name in the ZIP => absolute path */
    private array $files = [];

    /**
     * The ZIP's path; whoever asks for it deletes it. For a brand: the person's
     * own data, and the brand's when they opened it.
     */
    public function make(User $login, ?User $account = null): string
    {
        $user = $account ?? $login;
        $sections = $this->sections($login, $user);
        $path = tempnam(sys_get_temp_dir(), 'export');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('index.html', view('export.index', ['name' => $user->displayName(), 'sections' => $sections, 'made' => now()])->render());
        $zip->addFromString('data.json', json_encode($sections, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        foreach ($this->files as $name => $file) {
            $zip->addFile($file, $name);
        }
        $zip->close();

        return $path;
    }

    /** @return array<string, array<string, mixed>|list<array<string, mixed>>> title => one record, or a list of them */
    private function sections(User $login, User $user): array
    {
        $creator = $user->influencerProfile;
        $brand = $user->brandProfile;
        $when = fn ($at) => $at?->copy()->utc()->format('d.m.Y H:i').($at ? ' UTC' : '');
        $public = fn (?string $path) => $this->file($path ? public_path($path) : null, 'photos');
        $private = fn (?string $path) => $this->file($path ? Storage::disk('local')->path($path) : null, 'photos');
        $photos = fn (InfluencerProfile|BrandProfile $p) => [
            'Photos' => $p->photos()->map(fn (ProfilePhoto $x) => $public(ImageCropService::largest($x->path)))->filter()->values()->all(),
            'The whole pictures' => $p->photos()->map(fn (ProfilePhoto $x) => $private($x->whole))->filter()->values()->all(),
        ];
        $written = About::of($user);
        $shown = About::shown($user, $written);
        $about = [
            'Intro line' => $written->intro,
            'About' => $shown === null ? [] : [
                ...array_map(fn (array $a) => $a['question'].': '.$a['answer'], $shown['answers']),
                ...array_map(fn (array $d) => $d['label'].': '.$d['value'], $shown['details']),
                ...array_map(fn (array $h) => $h['days'].': '.$h['time'], $shown['hours']),
                ...array_map(fn (array $l) => $l['name'].': '.$l['url'], $shown['links']),
                ...array_filter([$shown['more']]),
            ],
        ];

        $bookings = Collaboration::query()
            ->where(fn ($q) => $creator ? $q->where('influencer_profile_id', $creator->id) : $q->where('brand_profile_id', $brand?->id ?? 0))
            ->with('offer', 'brand', 'influencer.user', 'slot', 'location', 'deliveryItems')->orderBy('id')->get();
        $titles = $bookings->mapWithKeys(fn (Collaboration $c) => [$c->id => $c->offer?->displayName()]);

        return array_filter([
            'Account' => [
                'Name' => $login->name,
                'Email' => $login->email,
                'Username' => $user->username,
                'Code' => $user->code,
                'Kind' => $user->typeLabel(),
                'Card number' => $creator ? $user->card_number : null,
                'Joined' => $when($user->created_at),
                'Works for' => Acting::seats($login)->map(fn (TeamMember $s) => $s->brand->business_name)->all() ?: null,
                'Terms accepted' => $user->terms_accepted_at ? 'Version '.$user->terms_version.', '.$when($user->terms_accepted_at) : null,
                'Public profile' => $user->guests_see_profile ? 'Yes' : 'No, members and brands only',
                'Appearance' => trim(($login->theme_mode ?: 'dark').', '.($login->accent_color ?: 'lime')),
                'Discover' => $creator ? ($login->discover_view === 'grid' ? 'Grid' : 'List') : null,
                'Notification settings' => $login->notification_settings,
            ],
            'Profile' => $creator ? [
                'Known as' => $creator->known_as,
                'Phone' => $creator->phone,
                'Date of birth' => $creator->born_on?->format('d.m.Y'),
                ...$photos($creator),
                ...$about,
                'City' => $creator->locations()->with('location')->orderBy('sort_order')->first()?->location?->name,
                'Niches' => $creator->niches()->with('contentNiche')->get()->map(fn ($n) => $n->contentNiche?->name)->filter()->values()->all(),
            ] : ($brand === null ? null : [
                'Business' => $brand?->business_name,
                'Your name' => $brand?->contact_name,
                'Phone' => $brand?->contact_phone,
                ...$photos($brand),
                ...$about,
                'Niches' => $brand->niches()->with('contentNiche')->orderBy('id')->get()->map(fn (BrandNiche $n) => $n->contentNiche?->name)->filter()->values()->all(),
                'Locations' => $brand?->locations()->orderBy('id')->pluck('formatted_address')->all() ?? [],
            ]),
            'Team' => $brand ? Team::of($brand)->map(fn (TeamMember $m) => ['Name' => $m->user->name, 'Email' => $m->user->email, 'Since' => $when($m->created_at)])->all() : null,
            'Plan' => $brand ? $this->plan($brand, $when) : null,
            'Invoices' => $brand ? Invoice::query()->where('brand_profile_id', $brand->id)->orderBy('issued_at')->get()->map(fn (Invoice $i) => ['Number' => $i->number, 'Date' => $i->issued_at->format('d.m.Y'), 'Amount' => Plan::money($i->total_cents, Currency::of($i->currency)), 'Status' => $i->status, 'Page' => $i->page_url])->all() : null,
            'Social media profiles' => $creator?->socials()->orderBy('id')->get()->map(fn ($s) => [
                'Platform' => $s->platform, 'Account' => '@'.$s->username, 'Followers' => $s->following_count, 'Counted' => $when($s->verified_at),
            ])->all() ?? array_map(fn (array $s) => ['Platform' => $s['platform'], 'Account' => '@'.$s['username']], $brand->socials ?? []),
            'Creators you saved' => $brand ? DB::table('saved_creators')->where('brand_profile_id', $brand->id)->orderBy('id')->get()->map(fn ($s) => ['Creator' => InfluencerProfile::query()->with('user')->find($s->influencer_profile_id)?->user?->displayName(), 'Since' => Carbon::parse($s->created_at)->format('d.m.Y')])->all() : null,
            'Brands you saved' => $creator ? DB::table('saved_brands')->join('brand_profiles', 'brand_profiles.id', '=', 'saved_brands.brand_profile_id')->where('influencer_profile_id', $creator->id)->orderBy('saved_brands.id')->get(['business_name', 'saved_brands.created_at'])->map(fn ($s) => ['Brand' => $s->business_name, 'Since' => Carbon::parse($s->created_at)->format('d.m.Y')])->all() : null,
            'Days you used it' => DB::table('member_days')->where('user_id', $login->id)->orderBy('day')->pluck('day')->map(fn ($d) => ['Day' => substr((string) $d, 0, 10)])->all(),
            'Application' => MembershipRequest::query()->whereRaw('lower(email) = ?', [strtolower((string) $login->email)])->orWhere('user_id', $user->id)->orderBy('id')->get()->map(fn (MembershipRequest $r) => [
                'Sent' => $when($r->created_at), 'Name' => $r->name, 'Business' => $r->business_name, 'City' => $r->details['city'] ?? null, 'Answer' => $r->status, 'Reason' => $r->decision_reason, 'Sent from (IP address)' => $r->ip,
            ])->all(),
            'Invitations' => $brand ? Offer::query()->where('brand_profile_id', $brand->id)->orderBy('id')->get()->map(fn (Offer $o) => [
                'Code' => $o->code, 'Name' => $o->displayName(), 'Published' => $when($o->created_at), 'About' => $o->description, 'Brief' => $o->brand_brief,
                'Rewards' => collect($o->rewards ?? [])->map(fn ($r) => $r['type'].': '.$r['details'])->all(),
                'Photos' => array_values(array_filter(array_map($public, [$o->feature_image, ...($o->gallery ?? [])]))),
            ])->all() : null,
            'Bookings and requests' => $bookings->map(fn (Collaboration $c) => [
                'Code' => $c->code, 'Invitation' => $titles[$c->id], 'With' => $creator ? $c->brand?->business_name : $c->influencer?->user?->displayName(), 'Status' => $c->status->value,
                'Date' => $when($c->slot?->starts_at), 'Place' => $c->location?->formatted_address, 'Note' => $c->intro_note, 'Asked' => $when($c->created_at),
                'Address for the gift' => $creator && is_array($c->gift_address) ? implode(', ', array_filter($c->gift_address)) : null,
                'Delivered' => array_values(array_filter([
                    ...$c->deliveryItems->filter(fn (DeliveryItem $i) => $creator || $i->sent_at !== null)
                        ->map(fn (DeliveryItem $i) => $i->kind === 'link' ? $i->url : $this->file(Storage::disk('local')->path((string) $i->path), 'content')),
                    $c->delivery_note,
                ])) ?: null,
                'Rating you gave' => $this->rating($c, $creator ? 'creator' : 'brand'),
                'Rating you got' => $c->ratingsShown() ? $this->rating($c, $creator ? 'brand' : 'creator') : null,
            ])->all(),
            'Invitations you opened' => $creator ? OfferView::query()->where('user_id', $user->id)->join('offers', 'offers.id', '=', 'offer_views.offer_id')->orderBy('offer_views.created_at')->get(['offers.name', 'offer_views.created_at'])->map(fn ($v) => ['Invitation' => $v->name, 'First opened' => Carbon::parse($v->created_at)->format('d.m.Y')])->all() : null,
            'Messages' => CollabMessage::query()->whereIn('collaboration_id', $bookings->modelKeys())->whereNull('deleted_at')->whereNull('removed_by_admin_at')->with('sender')->orderBy('collaboration_id')->orderBy('id')->get()->map(fn (CollabMessage $m) => [
                'Conversation' => $titles[$m->collaboration_id], 'From' => $m->sender_user_id === $user->id ? 'You' : $m->sender?->displayName(), 'Sent' => $when($m->created_at), 'Message' => $m->body,
                'Attachment' => $this->file($m->attachment_path ? Storage::disk('local')->path($m->attachment_path) : null, 'messages'),
                'Place' => $m->attachment_lat !== null ? $m->attachment_lat.', '.$m->attachment_lng : null,
            ])->all(),
            'Support' => SupportMessage::query()->whereHas('ticket', fn ($q) => $q->where('user_id', $login->id))->with('ticket')->orderBy('id')->get()->map(fn (SupportMessage $m) => [
                'Request' => $m->ticket->code, 'About' => SupportDesk::topicLabel($m->ticket->topic), 'From' => $m->staff ? 'Our team' : 'You', 'Sent' => $when($m->created_at), 'Message' => $m->body,
                'Attachment' => $this->file($m->attachment_path ? Storage::disk('local')->path($m->attachment_path) : null, 'support'),
            ])->all(),
            'What you did with bookings' => CollaborationEvent::query()->where('actor_user_id', $user->id)->orderBy('id')->get()->map(fn (CollaborationEvent $e) => [
                'Booking' => $titles[$e->collaboration_id] ?? null, 'What' => $e->type, 'When' => $when($e->created_at),
            ])->all(),
            'Messages you wrote for a brand' => $user->is($login) && $brand === null && $creator === null ? CollabMessage::query()->where('author_user_id', $login->id)->whereNull('deleted_at')->whereNull('removed_by_admin_at')->orderBy('id')->get()->map(fn (CollabMessage $m) => ['Sent' => $when($m->created_at), 'Message' => $m->body])->all() : null,
            'Updates' => $login->appNotifications()->where('type', '!=', 'message')->orderBy('id')->get()->map(fn ($n) => ['Update' => $n->title, 'Text' => $n->body, 'Sent' => $when($n->created_at)])->all(),
            'Reports you sent' => Report::query()->where('reporter_user_id', $user->id)->orderBy('id')->get()->map(fn (Report $r) => [
                'About' => $r->about, 'Reason' => Report::REASONS[$r->reason] ?? $r->reason, 'What you wrote' => $r->details, 'Sent' => $when($r->created_at), 'Answer' => Report::STATUSES[$r->status] ?? $r->status,
            ])->all(),
            'Blocked members' => Block::query()->where('user_id', $user->id)->with('blocked')->orderBy('id')->get()->map(fn (Block $b) => ['Member' => $b->blocked?->displayName(), 'Since' => $when($b->created_at)])->all(),
            'Where you’re signed in' => array_map(fn (array $s) => ['Device' => $s['name'], 'Last used' => $s['last_active_at'] ? $when(Carbon::parse($s['last_active_at'])) : null, 'IP address' => $s['ip']], SignIns::of($login)),
        ]);
    }

    /** @param \Closure(mixed): ?string $when @return array<string, mixed> */
    private function plan(BrandProfile $brand, \Closure $when): array
    {
        $now = Plans::of($brand);
        $paid = Plans::subscription($brand);

        return [
            'On' => $now->plan->name,
            'Until' => $when($now->until),
            'Subscription' => $paid?->plan ? $paid->plan->name.', '.Plan::money($paid->pays(), $paid->in()).' '.$paid->by()->words().', '.$paid->status : null,
            'Card' => $paid?->card_last4 ? $paid->card_brand.' ending in '.$paid->card_last4 : null,
            'Free time' => PlanGrant::query()->with('plan')->where('brand_profile_id', $brand->id)->where('reason', '!=', 'paid')->orderBy('id')->get()->map(fn (PlanGrant $g) => $g->plan->name.', '.$g->starts_at->format('d.m.Y').' to '.$g->ends_at->format('d.m.Y').': '.PlanGrant::REASONS[$g->reason])->all(),
            'Brought in by' => $brand->referredBy?->business_name,
            'Brought in' => BrandProfile::query()->where('referred_by_id', $brand->id)->orderBy('id')->pluck('business_name')->all() ?: null,
        ];
    }

    private function rating(Collaboration $c, string $by): ?string
    {
        return $c->{"{$by}_stars"} === null ? null : trim($c->{"{$by}_stars"}.' of 5 '.$c->{"{$by}_comment"});
    }

    /** Takes a file along, and says where it is in the ZIP. */
    private function file(?string $path, string $folder): ?string
    {
        if ($path === null || ! is_file($path)) {
            return null;
        }
        $name = $folder.'/'.basename($path);
        $this->files[$name] = $path;

        return $name;
    }
}
