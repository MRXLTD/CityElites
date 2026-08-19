<?php

namespace App\Models\Concerns;

use App\Models\Message;

/**
 * Shared by InfluencerProfile and BrandProfile — "how long does this
 * profile's own user typically take to reply to the OTHER party's
 * messages, across every conversation they're part of." Extracted from
 * InfluencerProfile (where it originated as the public profile's "Posts"
 * stat) when BrandProfile needed the identical computation, just with
 * the roles reversed (a brand's OWN reply time to influencers, rather
 * than an influencer's reply time to brands) — same predicate either
 * way: for every message from the OTHER party, how long until this
 * profile's own user's next message in that same thread. A user sending
 * several messages in a row before getting a reply only starts the
 * clock once, from the first of that run.
 *
 * Requires the using model to define conversations(): HasMany and expose
 * user_id — both InfluencerProfile and BrandProfile already do.
 */
trait HasReplyTimeStat
{
    public function averageReplyTimeLabel(): string
    {
        $conversationIds = $this->conversations()->pluck('id');

        if ($conversationIds->isEmpty()) {
            return '—';
        }

        // Event cards (offer sent/accepted/declined/cancelled) are
        // system-generated, not a real human reply — counting them here
        // would credit an instant automated card as a fast "reply" to
        // whatever the other party last said, skewing this stat.
        $messages = Message::whereIn('conversation_id', $conversationIds)
            ->whereNull('event_type')
            ->orderBy('conversation_id')
            ->orderBy('created_at')
            ->get(['conversation_id', 'sender_user_id', 'created_at']);

        $replyMinutes = [];

        foreach ($messages->groupBy('conversation_id') as $thread) {
            $pendingOtherPartyMessageAt = null;

            foreach ($thread as $message) {
                if ((int) $message->sender_user_id === (int) $this->user_id) {
                    if ($pendingOtherPartyMessageAt !== null) {
                        $replyMinutes[] = $pendingOtherPartyMessageAt->diffInMinutes($message->created_at);
                        $pendingOtherPartyMessageAt = null;
                    }
                } elseif ($pendingOtherPartyMessageAt === null) {
                    $pendingOtherPartyMessageAt = $message->created_at;
                }
            }
        }

        if (empty($replyMinutes)) {
            return '—';
        }

        return $this->formatDurationMinutes(array_sum($replyMinutes) / count($replyMinutes));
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
