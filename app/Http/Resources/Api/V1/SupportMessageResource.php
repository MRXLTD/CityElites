<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\SupportDesk\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Support message, shaped like a chat message (ThreadMessageResource) so
 * the apps draw it with the same bubbles. `staff`: written by the team.
 *
 * @mixin SupportMessage
 */
class SupportMessageResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SupportMessage $m */
        $m = $this->resource;
        $url = $m->attachment_path ? route('api.v1.support.attachment', $m->id, false) : null;

        return [
            'id' => (int) $m->id,
            'mine' => ! $m->staff,
            'staff' => (bool) $m->staff,
            'body' => $m->body,
            'photo_url' => $url && $m->attachment_name === null ? $url : null,
            'file' => $url && $m->attachment_name !== null ? [
                'url' => $url,
                'name' => (string) $m->attachment_name,
                'mime' => (string) $m->attachment_mime,
            ] : null,
            'location' => null,
            'edited' => false,
            'created_at' => $m->created_at->toIso8601String(),
            'changeable' => false,
        ];
    }
}
