<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\MemberCard;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The brands a creator wants to find again; nobody else sees the list (user decision 2026-12-26). */
class SavedBrandController extends Controller
{
    /**
     * Your saved brands
     *
     * The last one saved first; not who is paused, suspended or blocked.
     *
     * @return array{brands: list<array{username: string, name: string, image_url: string|null, city: string|null, audience: int|null, status: string, elite: bool}>}
     */
    public function index(Request $request): array
    {
        $found = BrandProfile::query()->select('brand_profiles.*')
            ->join('saved_brands', 'saved_brands.brand_profile_id', '=', 'brand_profiles.id')
            ->where('saved_brands.influencer_profile_id', $this->creator($request)->id)
            ->whereNotNull('brand_profiles.approved_at')
            ->whereHas('user', fn ($u) => $u->whereNull('suspended_at')->whereNull('paused_at'))
            ->whereNotIn('brand_profiles.user_id', Blocks::around($request->user()->id))
            ->with(['user', 'locations'])->orderByDesc('saved_brands.id')->limit(200)->get();

        $brands = [];
        foreach ($found as $brand) {
            $brands[] = MemberCard::brand($brand);
        }

        return ['brands' => $brands];
    }

    /**
     * Save a brand
     *
     * It is in Discover under Saved. The brand isn't told.
     *
     * @return array{saved: bool}
     */
    public function store(Request $request, string $username): array
    {
        $creator = $this->creator($request);
        $brand = $this->brand($username);
        abort_if($brand->approved_at === null || Blocks::between($request->user()->id, $brand->user_id), 404);
        DB::table('saved_brands')->insertOrIgnore(['influencer_profile_id' => $creator->id, 'brand_profile_id' => $brand->id, 'created_at' => now()]);

        return ['saved' => true];
    }

    /**
     * Take a brand off your list
     *
     * @return array{saved: bool}
     */
    public function destroy(Request $request, string $username): array
    {
        DB::table('saved_brands')->where('influencer_profile_id', $this->creator($request)->id)->where('brand_profile_id', $this->brand($username)->id)->delete();

        return ['saved' => false];
    }

    private function brand(string $username): BrandProfile
    {
        $brand = User::query()->where('username', strtolower($username))->where('account_type', 'brand')->whereNull('suspended_at')->firstOrFail()->brandProfile;
        abort_unless($brand !== null, 404);

        return $brand;
    }

    private function creator(Request $request): InfluencerProfile
    {
        $creator = $request->user()?->influencerProfile;
        abort_unless($creator, 403);

        return $creator;
    }
}
