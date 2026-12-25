<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Trust\Report;
use App\Domain\Trust\Reports;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private readonly Reports $reports) {}

    /**
     * Report something
     *
     * A `profile` (its `username`), an `invitation` (its `code`) or a
     * `conversation` of mine (its booking's `code`). Anyone may report a public
     * profile; without signing in they give their `name` and `email`. Our team
     * looks at every report, and emails whoever sent it what it decided.
     * `reason`: fake, scam, abuse, explicit, false, illegal or other (then
     * `details` says what).
     *
     * @response 201 array{status: string, email: string}
     */
    public function __invoke(Request $request): JsonResponse
    {
        // Guests too: the reporter may be nobody (cookie session or bearer token otherwise).
        $by = $request->user('sanctum') ?? $request->user();
        $data = $request->validate([
            'subject' => ['required', 'string', Rule::in(array_keys(Report::SUBJECTS))],
            'username' => ['required_if:subject,profile', 'nullable', 'string', 'max:255'],
            'code' => ['required_unless:subject,profile', 'nullable', 'string', 'max:10'],
            'reason' => ['required', 'string', Rule::in(array_keys(Report::REASONS))],
            'details' => ['required_if:reason,other', 'nullable', 'string', 'max:2000'],
            'name' => [Rule::requiredIf($by === null), 'nullable', 'string', 'max:255'],
            'email' => [Rule::requiredIf($by === null), 'nullable', 'email', 'max:255'],
        ], ['details.required_if' => 'Tell us what is wrong.']);
        abort_if($by === null && $data['subject'] !== 'profile', 401);

        $offer = $data['subject'] === 'invitation' ? Offer::query()->where('code', $data['code'])->firstOrFail() : null;
        $c = $data['subject'] === 'conversation' ? Collaboration::query()->where('code', $data['code'])->firstOrFail() : null;
        abort_if($c && ! $c->isParty($by), 404);
        $reported = match (true) {
            $offer !== null => $offer->campaign->brandProfile->user,
            $c !== null => $by->id === $c->influencerUserId() ? $c->brand->user : $c->influencer->user,
            default => User::query()->where('username', strtolower((string) $data['username']))->whereIn('account_type', ['influencer', 'brand'])->firstOrFail(),
        };
        abort_if($by?->is($reported) ?? false, 422, 'This is your own.');

        $report = $this->reports->file(
            $by,
            ['name' => $data['name'] ?? null, 'email' => $data['email'] ?? null],
            $data['subject'],
            $reported,
            (string) ($offer?->displayName() ?? $c?->offer?->displayName() ?? $reported->displayName()),
            $data['reason'],
            $data['details'] ?? null,
            $offer,
            $c,
        );

        return response()->json(['status' => 'received', 'email' => (string) $report->reporterEmail()], 201);
    }
}
