<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Messaging\CollabMessage;
use App\Domain\Messaging\ThreadService;
use App\Domain\Team\Acting;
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
            /** Who of the brand's team wrote it, for the team only; null for your own and in a team of one. */
            'author' => $this->author($m, $request),
            'body' => $m->body,
            'photo_url' => $m->attachment_path && $m->attachment_name === null ? route('api.v1.messages.attachment', $m->id, false) : null,
            'file' => $m->attachment_path && $m->attachment_name !== null ? [
                'url' => route('api.v1.messages.attachment', $m->id, false),
                'name' => (string) $m->attachment_name,
                'mime' => (string) $m->attachment_mime,
            ] : null,
            'location' => $m->attachment_lat !== null ? ['lat' => (float) $m->attachment_lat, 'lng' => (float) $m->attachment_lng] : null,
            'edited' => $m->edited_at !== null,
            'created_at' => $m->created_at->toIso8601String(),
            /** Can still be edited or unsent by you. */
            'changeable' => $m->isBy($request->user())
                && ! $m->isGone()
                && $m->created_at->gte(now()->subMinutes(ThreadService::EDIT_WINDOW_MINUTES)),
        ];
    }

    private function author(CollabMessage $m, Request $request): ?string
    {
        $login = Acting::login($request);
        if ($m->sender_user_id !== $request->user()->id || $m->author_user_id === null || $m->author_user_id === $login?->id) {
            return null;
        }

        return $m->author === null ? null : (string) $m->author->name;
    }
}
