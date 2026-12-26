<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanException;
use App\Domain\Billing\PlanGrant;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\BrandProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** One brand's plan: free months from the team, and ending what it has. */
class BrandPlanController extends Controller
{
    public function give(Request $request, User $user, Billing $billing): RedirectResponse
    {
        $brand = $this->brand($user);
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'months' => ['required', 'integer', 'min:1', 'max:24'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $plan = Plan::query()->findOrFail($data['plan_id']);
        $months = (int) $data['months'];
        if ($plan->isFree()) {
            return back()->with('admin_error', 'Choose a plan that costs something.');
        }
        try {
            $grant = $billing->giveMonths($brand, $plan, $months, 'gift', $request->user()->id, $data['note'] ?? null);
        } catch (PlanException $e) {
            return back()->with('admin_error', $e->getMessage());
        }
        $time = $months === 1 ? 'A free month' : $months.' free months';
        AppNotification::send($user, 'plan_gift', "{$time} of {$grant->plan->name} for you", 'A present from our team, until '.$grant->ends_at->format('j F Y').'.', '/settings/plan');

        return back()->with('admin_success', "{$brand->business_name} has {$grant->plan->name} for free until ".$grant->ends_at->format('j F Y').'.');
    }

    /** Free time that runs or is still to come. */
    public function end(User $user, PlanGrant $grant): RedirectResponse
    {
        $brand = $this->brand($user);
        abort_unless($grant->brand_profile_id === $brand->id, 404);
        $grant->starts_at->isFuture() ? $grant->delete() : $grant->forceFill(['ends_at' => now(), 'told_at' => now()])->save();

        return back()->with('admin_success', "The free time on {$grant->plan->name} is over.");
    }

    /** The subscription, at once and without money back (that is done at Stripe). */
    public function endSubscription(User $user, Billing $billing): RedirectResponse
    {
        try {
            $billing->end($this->brand($user));
        } catch (PlanException $e) {
            return back()->with('admin_error', $e->getMessage());
        }

        return back()->with('admin_success', 'The subscription is over. Nothing more is charged.');
    }

    private function brand(User $user): BrandProfile
    {
        return $user->brandProfile ?? abort(404);
    }
}
