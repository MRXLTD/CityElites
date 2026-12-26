<?php

namespace App\Domain\Notices;

use App\Domain\Team\TeamMember;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Something the team tells every member, all creators or all brands (user
 * decision 2026-12-25): in the Inbox, as a push or by email, as chosen. It
 * leaves in parts, a hundred people a minute, so that nothing else waits;
 * until everyone has it, it can be stopped.
 */
class Announcement extends Model
{
    public const AUDIENCES = ['all' => 'Everyone', 'creators' => 'Creators', 'brands' => 'Brands'];

    public const PART = 100;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['as_update' => 'boolean', 'as_push' => 'boolean', 'as_email' => 'boolean', 'stopped_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Who hears it: approved members who are neither paused nor suspended; of
     * a brand everybody in its team, each once, however many brands they work for.
     *
     * @return Builder<User>
     */
    public static function people(string $audience): Builder
    {
        $here = fn (Builder $q) => $q->where('account_status', 2)->whereNull('suspended_at')->whereNull('paused_at');
        $brands = TeamMember::query()->whereNotNull('user_id')
            ->whereIn('brand_profile_id', $here(User::query())->where('account_type', 'brand')->join('brand_profiles', 'brand_profiles.user_id', '=', 'users.id')->select('brand_profiles.id'))
            ->select('user_id');

        return User::query()->where(fn (Builder $q) => $q
            ->when($audience !== 'brands', fn (Builder $w) => $w->orWhere(fn (Builder $c) => $here($c)->where('account_type', 'influencer')))
            ->when($audience !== 'creators', fn (Builder $w) => $w->orWhereIn('id', $brands)));
    }

    /** The next part of what is waiting; how many people it reached. */
    public static function sendNext(): int
    {
        $lock = Cache::lock('announcements', 300);
        if (! $lock->get()) {
            return 0;
        }
        try {
            $next = self::query()->whereNull('finished_at')->whereNull('stopped_at')->orderBy('id')->first();

            return $next?->sendPart() ?? 0;
        } finally {
            $lock->release();
        }
    }

    private function sendPart(): int
    {
        $people = self::people($this->audience)->where('id', '>', $this->reached_user_id)->orderBy('id')->limit(self::PART)->get();
        foreach ($people as $person) {
            // Noted first: an email more than once is worse than one too few.
            $this->forceFill(['reached_user_id' => $person->id, 'recipients' => $this->recipients + 1])->save();
            $this->tell($person);
        }
        if ($people->count() < self::PART) {
            $this->forceFill(['finished_at' => now()])->save();
        }

        return $people->count();
    }

    /** One person, in the ways chosen that they have not switched off. */
    public function tell(User $person): void
    {
        $notice = new AppNotification(['user_id' => $person->id, 'type' => 'announcement', 'title' => $this->title, 'body' => $this->body, 'url' => $this->url]);
        if ($this->as_update) {
            $notice->save();
        }
        if ($this->as_push) {
            $notice->deliverPush($person);
        }
        if ($this->as_email) {
            NoticeEmails::send($person, $notice);
        }
    }

    /** @return 'Sent'|'Stopped'|'Being sent' */
    public function state(): string
    {
        return $this->finished_at ? 'Sent' : ($this->stopped_at ? 'Stopped' : 'Being sent');
    }
}
