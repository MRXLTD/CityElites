<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Trust\Block;
use App\Domain\Trust\Blocks;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Blocked members (user decision 2026-12-25): each no longer sees the other,
 * and no request, invitation or message passes between them. Nobody is told.
 */
class BlockController extends Controller
{
    public function __construct(private readonly Blocks $blocks) {}

    /**
     * Members I blocked
     *
     * @return array{data: list<array{username: string, name: string, image_url: string|null, since: string}>}
     */
    public function index(Request $request): array
    {
        return ['data' => Block::query()->where('user_id', $request->user()->id)->with('blocked')->latest('id')->get()
            ->filter(fn (Block $b) => $b->blocked !== null)
            ->map(fn (Block $b) => [
                'username' => (string) $b->blocked->username,
                'name' => (string) $b->blocked->displayName(),
                'image_url' => $b->blocked->profileImageUrl(),
                'since' => (string) $b->created_at->toIso8601String(),
            ])->values()->all()];
    }

    /**
     * Block a member
     *
     * Undecided requests between you end. With an upcoming booking it answers
     * 409 `open_bookings` and the booking's `code`: cancel that one first.
     *
     * @return array{data: list<array{username: string, name: string, image_url: string|null, since: string}>}
     */
    public function store(Request $request): array
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:255']]);
        $this->blocks->add($request->user(), $this->member($request, $data['username']));

        return $this->index($request);
    }

    /**
     * Unblock a member
     *
     * @return array{data: list<array{username: string, name: string, image_url: string|null, since: string}>}
     */
    public function destroy(Request $request, string $username): array
    {
        $this->blocks->remove($request->user(), $this->member($request, $username));

        return $this->index($request);
    }

    /** Only the other kind of member: two brands, or two creators, never meet here. */
    private function member(Request $request, string $username): User
    {
        return User::query()->where('username', strtolower($username))->whereIn('account_type', ['influencer', 'brand'])
            ->where('account_type', '!=', $request->user()->account_type)->firstOrFail();
    }
}
