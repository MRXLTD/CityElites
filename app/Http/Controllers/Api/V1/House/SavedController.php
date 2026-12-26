<?php

namespace App\Http\Controllers\Api\V1\House;

use App\Domain\Billing\Feature;
use App\Domain\Billing\Plans;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Models\InfluencerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The creators a brand wants to find again: one list for the whole team, nobody else sees it (user decision 2026-12-25). */
class SavedController extends Controller
{
    /**
     * Save a creator
     *
     * They are in the Club under `saved`. The creator isn't told.
     *
     * @return array{saved: bool}
     */
    public function store(Request $request, string $username): array
    {
        $brand = $this->brand($request);
        Plans::require($brand, Feature::Club);
        $creator = $this->creator($username);
        abort_if(Blocks::between($request->user()->id, $creator->user_id), 404);
        DB::table('saved_creators')->insertOrIgnore(['brand_profile_id' => $brand->id, 'influencer_profile_id' => $creator->id, 'created_at' => now()]);

        return ['saved' => true];
    }

    /**
     * Take a creator off the list
     *
     * @return array{saved: bool}
     */
    public function destroy(Request $request, string $username): array
    {
        DB::table('saved_creators')->where('brand_profile_id', $this->brand($request)->id)->where('influencer_profile_id', $this->creator($username)->id)->delete();

        return ['saved' => false];
    }

    private function creator(string $username): InfluencerProfile
    {
        $creator = User::query()->where('username', strtolower($username))->where('account_type', 'influencer')->whereNull('suspended_at')->firstOrFail()->influencerProfile;
        abort_unless($creator !== null, 404);

        return $creator;
    }

    private function brand(Request $request): BrandProfile
    {
        $brand = $request->user()?->brandProfile;
        abort_unless($brand, 403);

        return $brand;
    }
}
