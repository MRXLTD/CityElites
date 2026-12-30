<?php

namespace App\Console\Commands;

use App\Domain\Membership\MembershipRequest;
use App\Domain\Notices\InvitationMatch;
use App\Domain\Notices\Outbox;
use App\Domain\Notices\Push;
use App\Mail\AskAgainMail;
use Illuminate\Console\Command;

/** Whoever we could not take hears once that they may ask again, by day where they are (user decision 2026-12-30). */
class WelcomeToAskAgain extends Command
{
    protected $signature = 'membership:ask-again';

    protected $description = 'Tell declined applicants, once, that they are welcome to apply again';

    public function handle(Push $push): int
    {
        $sent = 0;
        MembershipRequest::query()->where('status', 'declined')->whereNull('welcomed_again_at')->where('ask_again_at', '<=', now())
            ->with('user.influencerProfile.locations.location', 'user.brandProfile.locations')->orderBy('id')
            ->each(function (MembershipRequest $r) use ($push, &$sent) {
                $user = $r->user;
                $here = now(match (true) {
                    $user?->influencerProfile !== null => InvitationMatch::timezone($user->influencerProfile),
                    default => $user?->brandProfile?->locations->first()?->timezone ?: 'Europe/Riga',
                })->hour;
                if ($here < (int) config('notices.quiet_before') || $here >= (int) config('notices.quiet_from')) {
                    return;
                }
                $r->forceFill(['welcomed_again_at' => now()])->save();
                // They applied again meanwhile, or are a member after all; a paused or suspended account hears nothing.
                $newer = MembershipRequest::query()->whereKeyNot($r->id)->where('id', '>', $r->id)->whereRaw('lower(email) = ?', [mb_strtolower($r->email)])->exists();
                if ($newer || ($user && (($user->account_type === 'influencer' && $user->isApproved()) || $user->isSuspended() || $user->paused_at !== null))) {
                    return;
                }
                Outbox::to($r->email, new AskAgainMail($r), $r->name);
                if ($user) {
                    $push->send($user, ['title' => 'You’re welcome to apply again', 'body' => 'We’d be happy to look at your request once more.', 'url' => '/', 'icon' => null, 'tag' => 'ask-again', 'type' => 'ask_again', 'brand' => null]);
                }
                $sent++;
            });
        $this->info("Welcome to apply again: {$sent}.");

        return self::SUCCESS;
    }
}
