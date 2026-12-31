<?php

namespace Tests\Feature;

use App\Domain\Membership\MembershipRequest;
use App\Domain\Membership\Retention;
use App\Domain\Site\SiteTexts;
use App\Domain\Trust\Report;
use App\Models\CancelledCard;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Terms and privacy policy: public, in the club's own type, editable by an owner, and the periods they promise are kept. */
class LegalPagesTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_both_pages_name_the_company_and_leave_no_placeholder(): void
    {
        foreach (SiteTexts::PAGES as $page => $title) {
            $answer = $this->getJson("/api/v1/pages/{$page}")->assertOk()->assertJsonPath('title', $title);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $answer->json('version'));
            $text = json_encode($answer->json('blocks'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach (['MRX LTD', '14174587', 'BH16 6FA', config('app.support_email')] as $must) {
                $this->assertStringContainsString($must, $text, "$page names $must");
            }
            $this->assertDoesNotMatchRegularExpression('/\{[a-z]+\}/', $text, "$page has no placeholder left");
            $this->assertContains('heading', array_column($answer->json('blocks'), 'kind'));
            $this->assertContains('list', array_column($answer->json('blocks'), 'kind'));
            $this->get("/{$page}")->assertOk();
        }
        $this->getJson('/api/v1/pages/imprint')->assertNotFound();
    }

    public function test_an_owner_changes_a_text_and_goes_back_to_the_original(): void
    {
        $owner = $this->makeUser('admin', ['account_status' => 1, 'admin_role' => 'owner']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-03 12:00'));
        $this->actingAs($owner)->get(route('admin.texts.index'))->assertOk()->assertSee('Terms of service');
        $this->actingAs($owner)->get(route('admin.texts.edit', 'terms'))->assertOk()->assertSee('## 1. Who we are');
        $this->actingAs($owner)->post(route('admin.texts.update', 'terms'), ['body' => "## New terms\r\n\r\nBe kind, says **{app}**.\r\n\r\n- One\r\n- Two\r\n  goes on"])->assertSessionHas('admin_success');

        $this->getJson('/api/v1/pages/terms')->assertOk()->assertJsonPath('version', '2027-02-03')->assertExactJson([
            'page' => 'terms', 'title' => 'Terms of service', 'version' => '2027-02-03', 'blocks' => [
                ['kind' => 'heading', 'text' => 'New terms', 'items' => []],
                ['kind' => 'text', 'text' => 'Be kind, says **'.config('app.name').'**.', 'items' => []],
                ['kind' => 'list', 'text' => '', 'items' => ['One', 'Two goes on']],
            ],
        ]);
        $this->actingAs($owner)->post(route('admin.texts.update', 'terms'), ['original' => 1])->assertSessionHas('admin_success');
        $this->assertSame(0, SiteTexts::query()->count());

        $manager = $this->makeUser('admin', ['account_status' => 1, 'admin_role' => 'manager']);
        $this->actingAs($manager)->get(route('admin.texts.edit', 'terms'))->assertForbidden();
    }

    /** The periods stand in the privacy policy: whoever changes one changes the other. */
    public function test_what_the_privacy_policy_promises_to_forget_is_forgotten(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('proofs/a.png', 'x');
        $policy = SiteTexts::original('privacy');
        foreach (['After three years only those two remain' => Retention::CANCELLED_YEARS === 3, 'Applications we decline**: two years' => Retention::APPLICATION_YEARS === 2, 'Messages from the contact form**: two years' => Retention::CONTACT_YEARS === 2, 'Decided reports**: three years' => Retention::REPORT_YEARS === 3, 'up to 90 days' => config('notices.errors_kept_days') === 90, 'never handed in**: 60 days' => Retention::LEFT_PICTURES_DAYS === 60, 'opened {app}**: 13 months' => Retention::USAGE_MONTHS === 13, 'address for a gift**: 30 days' => Retention::GIFT_ADDRESS_DAYS === 30] as $words => $kept) {
            $this->assertStringContainsString($words, $policy);
            $this->assertTrue($kept, $words);
        }

        $old = CancelledCard::query()->create(['card_number' => '10101010', 'username' => 'elena', 'name' => 'Elena', 'email' => 'elena@example.test', 'account_type' => 'influencer', 'how' => 'member', 'reason' => 'Moving', 'joined_at' => now()->subYears(5), 'cancelled_at' => now()->subYears(3)->subDay()]);
        $recent = CancelledCard::query()->create(['card_number' => '20202020', 'name' => 'Laura', 'email' => 'laura@example.test', 'account_type' => 'influencer', 'how' => 'member', 'joined_at' => now()->subYears(5), 'cancelled_at' => now()->subYears(2)]);
        MembershipRequest::query()->create(['type' => 'creator', 'email' => 'a@example.test', 'name' => 'A', 'details' => [], 'status' => 'declined', 'proof_path' => 'proofs/a.png'])->forceFill(['reviewed_at' => now()->subYears(2)->subDay()])->save();
        MembershipRequest::query()->create(['type' => 'creator', 'email' => 'b@example.test', 'name' => 'B', 'details' => [], 'status' => 'pending'])->forceFill(['created_at' => now()->subYears(3)])->save();
        ContactMessage::query()->create(['name' => 'C', 'email' => 'c@example.test', 'topic' => 'other', 'message' => 'Hi'])->forceFill(['created_at' => now()->subYears(2)->subDay()])->save();
        Report::query()->create(['subject' => 'profile', 'about' => 'X', 'reason' => 'fake', 'reporter_name' => 'D', 'reporter_email' => 'd@example.test', 'status' => 'dismissed'])->forceFill(['decided_at' => now()->subYears(3)->subDay()])->save();
        $open = Report::query()->create(['subject' => 'profile', 'about' => 'Y', 'reason' => 'fake', 'reporter_name' => 'E', 'reporter_email' => 'e@example.test']);

        Retention::sweep();

        $this->assertSame(['10101010', 'elena', 'A former member', '', null], array_values($old->fresh()->only(['card_number', 'username', 'name', 'email', 'reason'])));
        $this->assertSame('laura@example.test', $recent->fresh()->email);
        $this->assertSame(['b@example.test'], MembershipRequest::query()->pluck('email')->all());
        Storage::disk('local')->assertMissing('proofs/a.png');
        $this->assertSame(0, ContactMessage::query()->count());
        $this->assertSame([$open->id], Report::query()->pluck('id')->all());
    }

    public function test_cancelling_an_account_takes_its_application_along(): void
    {
        $user = $this->makeInfluencer()->user;
        MembershipRequest::query()->create(['type' => 'creator', 'email' => strtoupper($user->email), 'name' => 'A', 'details' => [], 'status' => 'approved', 'user_id' => $user->id]);
        ContactMessage::query()->create(['name' => 'A', 'email' => $user->email, 'topic' => 'other', 'message' => 'Hi']);
        app(\App\Domain\Collaboration\Removal::class)->user($user, $user, 'member');
        $this->assertSame([0, 0], [MembershipRequest::query()->count(), ContactMessage::query()->count()]);
    }
}
