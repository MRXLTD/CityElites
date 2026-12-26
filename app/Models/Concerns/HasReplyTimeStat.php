<?php

namespace App\Models\Concerns;

use App\Domain\Collaboration\Collaboration;
use App\Models\BrandProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How long a member usually takes to answer the other side. Several messages in
 * a row start the clock once, with the first of them.
 */
trait HasReplyTimeStat
{
    public function averageReplyTimeLabel(): string
    {
        $minutes = $this->averageReplyMinutes();

        return $minutes === null ? '—' : $this->formatDurationMinutes($minutes);
    }

    /**
     * Average minutes from the other party's message (the first of a run) to
     * this profile's next message, across the conversations of its bookings. Null when there is nothing to measure yet.
     */
    public function averageReplyMinutes(): ?float
    {
        $column = $this instanceof BrandProfile ? 'brand_profile_id' : 'influencer_profile_id';
        $messages = DB::table('collab_messages')
            ->whereIn('collaboration_id', Collaboration::query()->where($column, $this->id)->select('id'))
            ->whereNull('deleted_at')
            ->orderBy('collaboration_id')->orderBy('created_at')->orderBy('id')
            ->get(['collaboration_id', 'sender_user_id', 'created_at']);
        $replyMinutes = $this->replyGaps($messages->groupBy('collaboration_id'));

        return $replyMinutes === [] ? null : array_sum($replyMinutes) / count($replyMinutes);
    }

    /**
     * @param  iterable<iterable<object>>  $threads
     * @return list<float>
     */
    private function replyGaps(iterable $threads): array
    {
        $gaps = [];
        foreach ($threads as $thread) {
            $waitingSince = null;
            foreach ($thread as $message) {
                $at = Carbon::parse($message->created_at);
                if ((int) $message->sender_user_id === (int) $this->user_id) {
                    if ($waitingSince !== null) {
                        $gaps[] = (float) $waitingSince->diffInMinutes($at);
                        $waitingSince = null;
                    }
                } elseif ($waitingSince === null) {
                    $waitingSince = $at;
                }
            }
        }

        return $gaps;
    }

    /**
     * "12h, 2d, 1w, 1m, 1y" — deliberately no separate minutes unit (the
     * smallest example given when this was first specified was hours,
     * and a "m" for minutes would collide with "m" for months in this
     * same format) — anything under an hour still displays as a minimum
     * of "1h" rather than introducing a 6th unit.
     */
    private function formatDurationMinutes(float $minutes): string
    {
        $hours = $minutes / 60;

        if ($hours < 24) {
            return max(1, (int) round($hours)).'h';
        }

        $days = $hours / 24;

        if ($days < 7) {
            return (int) round($days).'d';
        }

        $weeks = $days / 7;

        if ($weeks < 4) {
            return (int) round($weeks).'w';
        }

        $months = $days / 30;

        if ($months < 12) {
            return (int) round($months).'m';
        }

        return (int) round($days / 365).'y';
    }
}
