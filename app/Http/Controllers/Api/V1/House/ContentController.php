<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\DeliveredContent;
use App\Domain\Collaboration\DeliveryItem;
use App\Domain\Collaboration\Reputation;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\Offer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Everything creators have delivered to the brand (user decision 2026-12-31). */
class ContentController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * All delivered content
     *
     * What creators handed in, booking by booking, the newest first. With
     * `invitation` (its code) only what belongs to that one. A plan may leave
     * it out: 403 `plan_limit`.
     *
     * @response array{data: list<array{booking: string, delivered_at: string|null, invitation: array{code: string, title: string}, creator: array{name: string, username: string|null, image_url: string|null, elite: bool}, links: list<string>, pictures: list<array{id: int, url: string}>}>, meta: array{total: int, page: int, last_page: int}, invitations: list<array{code: string, title: string}>}
     */
    public function index(Request $request): JsonResponse
    {
        $brand = $this->brand($request);
        $code = $request->validate(['invitation' => ['sometimes', 'nullable', 'string', 'max:10'], 'page' => ['sometimes', 'integer', 'min:1']])['invitation'] ?? null;
        $page = DeliveredContent::bookings($brand, $code)->paginate(self::PER_PAGE);
        $elite = Reputation::elite($page->getCollection()->pluck('influencer_profile_id'));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Collaboration $c) => [
                'booking' => (string) $c->code,
                'delivered_at' => $c->delivered_at?->toIso8601String(),
                'invitation' => ['code' => (string) $c->offer?->code, 'title' => (string) $c->offer?->displayName()],
                'creator' => [
                    'name' => $c->influencer->user->displayName(),
                    'username' => $c->influencer->user->username,
                    'image_url' => $c->influencer->profileImageUrl(),
                    'elite' => (bool) ($elite[$c->influencer_profile_id] ?? false),
                ],
                'links' => $c->deliveryItems->where('kind', 'link')->pluck('url')->map(fn ($url) => (string) $url)->values()->all(),
                /** Each needs the member's own login, as in the booking. */
                'pictures' => $c->deliveryItems->where('kind', 'picture')->map(fn (DeliveryItem $i) => ['id' => (int) $i->id, 'url' => "/api/v1/collaborations/{$c->code}/pictures/{$i->id}"])->values()->all(),
            ])->values()->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            /** Those with something delivered, to choose from. */
            'invitations' => Offer::query()->whereIn('id', DeliveredContent::bookings($brand)->reorder()->select('offer_id'))->orderByDesc('id')->get()
                ->map(fn (Offer $o) => ['code' => (string) $o->code, 'title' => (string) $o->displayName()])->values()->all(),
        ]);
    }

    /**
     * Download all delivered content
     *
     * One ZIP with the pictures (the newest 500) and a text with every link; with `invitation` only that one's.
     */
    public function download(Request $request): BinaryFileResponse
    {
        $brand = $this->brand($request);
        $code = $request->validate(['invitation' => ['sometimes', 'nullable', 'string', 'max:10']])['invitation'] ?? null;
        $name = Str::slug($brand->business_name.' content '.now()->toDateString()).'.zip';

        return response()->download(DeliveredContent::zip($brand, $code), $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    private function brand(Request $request): BrandProfile
    {
        $brand = $request->user()?->brandProfile;
        abort_unless($brand, 403);
        Plans::require($brand, Feature::Content);

        return $brand;
    }
}
