<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\ApnsService;
use App\Services\WebPushService;
use Illuminate\Http\RedirectResponse;

/**
 * Admin counterpart to web push: the user edit page lists the devices a
 * user opted in on, can send a test push (synchronously, so the result
 * is reported back) and can remove a device.
 */
class PushSubscriptionController extends Controller
{
    public function test(User $user, WebPushService $web, ApnsService $apple): RedirectResponse
    {
        $back = redirect()->route('admin.users.edit', $user);
        $subscriptions = $web->isConfigured() ? PushSubscription::where('user_id', $user->id)->get() : collect();
        $phones = $apple->isConfigured() ? $user->devices()->where('platform', 'ios')->get() : collect();
        $devices = $subscriptions->count() + $phones->count();

        if ($devices === 0) {
            return $back->with('admin_error', $user->pushSubscriptions()->exists() || $user->devices()->exists()
                ? 'Push is not set up: fill in its keys in Settings.'
                : 'This user has no devices with push turned on.');
        }

        $payload = [
            'title' => (string) config('app.name'),
            'body' => 'A test from the team: push works on this device.',
            'url' => '/inbox?tab=updates',
            'tag' => 'admin-test',
            'type' => 'admin_test',
        ];
        $delivered = ($subscriptions->isEmpty() ? 0 : $web->deliver($subscriptions->all(), $payload)) + ($phones->isEmpty() ? 0 : $apple->deliver($phones->all(), $payload));

        return $delivered > 0
            ? $back->with('admin_success', "Test push accepted for {$delivered} of {$devices} device(s).")
            : $back->with('admin_error', 'No device accepted the test push (expired devices were removed).');
    }

    public function destroy(User $user, PushSubscription $pushSubscription): RedirectResponse
    {
        abort_unless($pushSubscription->user_id === $user->id, 404);

        $pushSubscription->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'Device removed.');
    }

    public function destroyPhone(User $user, Device $device): RedirectResponse
    {
        abort_unless($device->user_id === $user->id, 404);

        $device->delete();

        return redirect()->route('admin.users.edit', $user)->with('admin_success', 'iPhone removed. It takes push again once the app is opened there.');
    }
}
