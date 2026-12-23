<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Http\RedirectResponse;

/**
 * Admin counterpart to web push: the user edit page lists the devices a
 * user opted in on, can send a test push (synchronously, so the result
 * is reported back) and can remove a device.
 */
class PushSubscriptionController extends Controller
{
    public function test(User $user, WebPushService $push): RedirectResponse
    {
        $back = redirect()->route('admin.users.edit', $user);

        if (! $push->isConfigured()) {
            return $back->with('admin_error', 'Web push is not configured (VAPID keys are blank in Settings).');
        }

        $subscriptions = PushSubscription::where('user_id', $user->id)->get();

        if ($subscriptions->isEmpty()) {
            return $back->with('admin_error', 'This user has no devices with push turned on.');
        }

        $delivered = $push->deliver($subscriptions->all(), [
            'title' => config('app.name'),
            'body' => 'Test notification from support — push is working on this device.',
            'url' => '/inbox?tab=updates',
            'tag' => 'admin-test',
            'type' => 'admin_test',
        ]);

        return $delivered > 0
            ? $back->with('admin_success', "Test push accepted for {$delivered} of {$subscriptions->count()} device(s).")
            : $back->with('admin_error', 'No device accepted the test push (expired devices were removed).');
    }

    public function destroy(User $user, PushSubscription $pushSubscription): RedirectResponse
    {
        abort_unless($pushSubscription->user_id === $user->id, 404);

        $pushSubscription->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Device removed.');
    }
}
