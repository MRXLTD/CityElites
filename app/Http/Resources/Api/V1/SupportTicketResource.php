<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\SupportDesk\SupportDesk;
use App\Domain\SupportDesk\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Support request as the member sees it in their list.
 *
 * @mixin SupportTicket
 */
class SupportTicketResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SupportTicket $t */
        $t = $this->resource;
        $last = $t->latestMessage;

        return [
            'code' => $t->code,
            'subject' => $t->subject,
            /** What it is about, as chosen when it was opened; null for older ones. */
            'topic' => SupportDesk::topicLabel($t->topic),
            'open' => ! $t->isClosed(),
            /** Who closed it: `you` or `support`; null while open. */
            'closed_by' => $t->isClosed() ? ($t->closed_by_staff ? 'support' : 'you') : null,
            'closed_at' => $t->closed_at?->toIso8601String(),
            'last_message' => $last ? ($last->body ?? ($last->attachment_name ?? w('Photo'))) : null,
            'last_from_support' => (bool) ($last?->staff ?? false),
            'last_at' => ($t->last_message_at ?? $t->created_at)->toIso8601String(),
            'unread' => (int) $t->unreadForMember(),
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
