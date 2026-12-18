<?php

namespace App\Http\Middleware;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\OfferSlot;
use App\Domain\Membership\MembershipRequest;
use App\Domain\Messaging\CollabMessage;
use App\Models\AdminAction;
use App\Models\Campaign;
use App\Models\ContactMessage;
use App\Models\Offer;
use App\Models\User;
use App\Services\EnvFileService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes every change made in /admin to the log: who, what, about whom and
 * with which values. Refused and failed ones are not actions, so they are not
 * logged. Passwords, codes and setting values never are.
 */
class LogAdminAction
{
    private const NEVER = ['_token', '_method', 'password', 'current_password', 'password_confirmation', 'code', 'secret', 'env', 'tz', 'reply', 'body'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $admin = $request->user();
        // Read before the action: afterwards the subject may be gone.
        [$code, $label] = self::subject($request);
        $before = $request->routeIs('admin.settings.*') ? app(EnvFileService::class)->values() : null;

        $response = $next($request);

        if ($response->isRedirection() && $admin && in_array('admin_success', (array) session('_flash.new', []), true)) {
            AdminAction::query()->create([
                'admin_user_id' => $admin->id,
                'admin_name' => $admin->name,
                'action' => mb_substr((string) preg_replace('/^admin\./', '', (string) $request->route()?->getName()), 0, 80),
                'subject_code' => $code,
                'subject_label' => $label === null ? null : mb_substr($label, 0, 255),
                'details' => array_filter([
                    'result' => (string) session('admin_success'),
                    'values' => self::values($request),
                    'settings' => $before === null ? null : self::changedKeys($before),
                ]) ?: null,
                'ip' => $request->ip(),
            ]);
        }

        return $response;
    }

    /** @return array{0: string|null, 1: string|null} the public code (if it has one) and a name */
    private static function subject(Request $request): array
    {
        $params = collect($request->route()?->parameters() ?? [])->filter(fn ($p) => is_object($p));

        foreach ([Collaboration::class, Offer::class, User::class, OfferSlot::class, CollabMessage::class, MembershipRequest::class, ContactMessage::class, Campaign::class] as $class) {
            $m = $params->first(fn ($p) => $p instanceof $class);
            if (! $m) {
                continue;
            }

            return match (true) {
                $m instanceof Collaboration => [$m->code, $m->offer?->displayName()],
                $m instanceof Offer => [$m->code, $m->displayName()],
                $m instanceof User => [$m->code, $m->displayName()],
                $m instanceof OfferSlot => [$m->offer?->code, $m->offer?->displayName()],
                $m instanceof CollabMessage => [$m->collaboration?->code, 'Message from '.$m->sender?->displayName()],
                $m instanceof MembershipRequest => [null, $m->displayName()],
                $m instanceof ContactMessage => [null, $m->name],
                default => [null, $m->name],
            };
        }

        return [null, null];
    }

    /** @return array<string, mixed> */
    private static function values(Request $request): array
    {
        return collect($request->except(self::NEVER))
            ->map(fn ($v) => is_array($v) ? mb_substr((string) json_encode($v, JSON_UNESCAPED_UNICODE), 0, 300) : mb_substr((string) $v, 0, 300))
            ->filter(fn ($v) => $v !== '')
            ->merge($request->filled('password') ? ['password' => '(changed)'] : [])
            ->all();
    }

    /** @param array<string, string> $before @return list<string> names only: the values include every secret */
    private static function changedKeys(array $before): array
    {
        $after = app(EnvFileService::class)->values();

        return array_values(array_filter(array_unique([...array_keys($before), ...array_keys($after)]), fn ($k) => ($before[$k] ?? null) !== ($after[$k] ?? null)));
    }
}
