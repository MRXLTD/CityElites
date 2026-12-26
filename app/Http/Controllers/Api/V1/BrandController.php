<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Team\Acting;
use App\Domain\Team\Team;
use App\Domain\Team\TeamMember;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One login for several brands (user decision 2026-12-25): hotel groups and agencies change between them. */
class BrandController extends Controller
{
    public function __construct(private readonly Team $team) {}

    /**
     * Work for another brand
     *
     * `brand`: the code of one of `brands` in GET /me. From then on send it as
     * the header `X-Brand` with every request, so that two windows never mix
     * their brands. A paused brand comes back this way.
     */
    public function choose(Request $request): UserResource
    {
        $login = Acting::login($request);
        $code = strtoupper((string) $request->validate(['brand' => ['required', 'string', 'size:5']])['brand']);
        $seat = Acting::seats($login)->first(fn (TeamMember $s) => $s->brand->user->code === $code);
        abort_unless($seat !== null, 404);
        $this->team->choose($login, $seat);

        return $this->as($login->fresh(), $code);
    }

    /**
     * Open another brand
     *
     * For somebody who logs in for a brand already. It sets itself up and waits
     * for our approval like the first one, and has its own team, bookings and plan.
     * Refused (`one_brand`) while `several_brands` in GET /me is false.
     */
    public function store(Request $request): JsonResponse
    {
        $login = Acting::login($request);
        abort_unless($login->isBrandSide(), 403);
        $name = trim((string) $request->validate(['business_name' => ['required', 'string', 'min:2', 'max:255']])['business_name']);
        $brand = $this->team->open($login, $name);

        return $this->as($login->fresh(), (string) $brand->user->code)->response()->setStatusCode(201);
    }

    /**
     * Leave the team
     *
     * Of the brand shown now. Whoever opened it can't (`main_stays`): they
     * pause or cancel the membership. `signed_in` is false when it was the
     * login's only brand: the login is gone then.
     */
    public function leave(Request $request): JsonResponse
    {
        $acting = Acting::for($request->user());
        abort_unless($acting->seat !== null, 403);
        $goesOn = Acting::seats($acting->login)->count() > 1;
        $this->team->remove($acting->seat);
        if (! $goesOn && $request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['left' => true, 'signed_in' => $goesOn]);
    }

    private function as(User $login, string $code): UserResource
    {
        Acting::begin($login, $code);

        return new UserResource($login);
    }
}
