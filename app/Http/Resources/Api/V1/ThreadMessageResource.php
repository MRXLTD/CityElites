<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Messaging\CollabMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CollabMessage
 */
class ThreadMessageResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CollabMessage $m */
        $m = $this->resource;

        return [
            'id' => (int) $m->id,
            'mine' => $m->sender_user_id === $request->user()->id,
            'body' => $m->body,
            'photo_url' => $m->attachment_path ? route('api.v1.messages.attachment', $m->id, false) : null,
            'edited' => $m->edited_at !== null,
            'created_at' => $m->created_at->toIso8601String(),
            /** Can still be edited or unsent by you. */
            'changeable' => $m->sender_user_id === $request->user()->id
                && ! $m->isGone()
                && $m->created_at->gte(now()->subMinutes(\App\Domain\Messaging\ThreadService::EDIT_WINDOW_MINUTES)),
        ];
    }
}
