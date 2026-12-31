<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\CardStyle;
use App\Domain\Collaboration\Reputation;
use App\Domain\Notices\NoticeKind;
use App\Domain\Team\Acting;
use App\Domain\Words\Language;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PreferencesController extends Controller
{
    /**
     * Update preferences
     *
     * Appearance (auto/light/dark), accent colour, the message chime, Discover's
     * cards (`discover_view`: large ones as a list, or a grid of tall ones) and the
     * member card's finish and shimmer (a creator's status must have unlocked
     * them: GET /me/card `unlocked`), and which emails and push notifications
     * they want (`notifications`, the kinds of GET /me), and the `language`
     * they read (one of GET /me's `languages`).
     * Send only the fields that change.
     */
    public function __invoke(Request $request): UserResource
    {
        $data = $request->validate([
            'theme_mode' => ['sometimes', 'string', Rule::in(['auto', 'light', 'dark'])],
            'accent_color' => ['sometimes', 'string', Rule::in(User::ACCENT_COLORS)],
            'notification_sound_enabled' => ['sometimes', 'boolean'],
            'discover_view' => ['sometimes', 'string', Rule::in(['list', 'grid'])],
            // Which there are is the admin's to say, so the description of the API names none.
            'language' => ['sometimes', 'string', 'max:8', fn (string $a, mixed $value, \Closure $fail) => isset(Language::active()[$value]) || $fail(w('Choose one of the languages.'))],
            'card_finish' => ['sometimes', 'string', Rule::in(User::CARD_FINISHES)],
            'card_shimmer' => ['sometimes', 'string', Rule::in(User::CARD_SHIMMERS)],
            'notifications' => ['sometimes', 'array', 'max:10'],
            'notifications.*.kind' => ['required', 'string', Rule::in(array_keys(NoticeKind::LABELS))],
            'notifications.*.email' => ['sometimes', 'boolean'],
            'notifications.*.push' => ['sometimes', 'boolean'],
        ]);

        // How the app looks and what they hear about is the person's own, whichever brand they work for.
        $user = Acting::login($request);
        if (isset($data['card_finish']) || isset($data['card_shimmer'])) {
            $status = $user->influencerProfile ? Reputation::forCreator($user->influencerProfile)['status'] : 'member';
            foreach (['card_finish' => CardStyle::finishesFor($status), 'card_shimmer' => CardStyle::shimmersFor($status)] as $field => $open) {
                if (isset($data[$field]) && ! in_array($data[$field], $open, true)) {
                    $needs = CardStyle::statusFor($data[$field]);
                    throw ValidationException::withMessages([$field => w('{labels} comes with {labels2} status.', ['labels' => w(CardStyle::LABELS[$data[$field]]), 'labels2' => w(Reputation::LABELS[$needs])])]);
                }
            }
        }

        if (isset($data['notifications'])) {
            NoticeKind::save($user, array_column($data['notifications'], null, 'kind'));
            unset($data['notifications']);
        }
        $user->update($data);

        return new UserResource($user->fresh());
    }

    /**
     * Welcomed
     *
     * The member has seen that they were approved (`welcome`) or that logging
     * in ended their pause (`welcome_back`), and goes on to the app.
     */
    public function welcomed(Request $request): UserResource
    {
        $request->user()->forceFill(['resumed_at' => null, 'greet_at' => null])->saveQuietly();

        return new UserResource($request->user());
    }
}
