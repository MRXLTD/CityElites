<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Notices\EmailSwitch;
use App\Domain\Notices\NoticeKind;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailsOffController extends Controller
{
    /**
     * Turn a kind of email off
     *
     * From the link at the foot of an email, without logging in. Mail apps post
     * here by themselves when somebody presses their "Unsubscribe".
     *
     * @unauthenticated
     *
     * @response array{kind: string, label: string}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'member' => ['required', 'string', 'size:5'],
            'kind' => ['required', 'string', 'max:20'],
            'signature' => ['required', 'string', 'size:32'],
        ]);
        $user = EmailSwitch::matches($data['member'], $data['kind'], $data['signature']) ? User::query()->where('code', $data['member'])->first() : null;
        if (! $user || ! in_array($data['kind'], NoticeKind::for($user), true)) {
            return response()->json(['error' => ['code' => 'invalid_link', 'message' => 'This link does not work. Log in and turn the emails off in App settings.', 'context' => (object) []]], 422);
        }
        NoticeKind::save($user, [$data['kind'] => ['email' => false]]);

        return response()->json(['kind' => (string) $data['kind'], 'label' => (string) (NoticeKind::LABELS + NoticeKind::ADMIN_LABELS)[$data['kind']]]);
    }
}
