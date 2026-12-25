<?php

namespace Tests\Feature\Social;

use App\Domain\Social\AccountProof;
use App\Models\InfluencerProfile;
use App\Models\InfluencerSocial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** A creator shows that an account is theirs with their own code in its bio (user decision 2026-12-25). */
class AccountProofTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private InfluencerProfile $creator;

    protected function setUp(): void
    {
        parent::setUp();
        config(['socials.enabled' => true, 'socials.fake' => false, 'socials.delay_ms' => 0, 'socials.proxy.url' => null, 'socials.proxy.webshare.username' => null, 'cache.default' => 'array']);
        Http::preventStrayRequests();
        $this->withoutDefer();
        $this->creator = $this->makeInfluencer();
        $this->creator->socials()->delete();
        $this->creator->socials()->create(['platform' => 'tiktok', 'username' => 'mia']);
        Sanctum::actingAs($this->creator->user);
    }

    private function page(string $bio, int $status = 0): string
    {
        $data = ['__DEFAULT_SCOPE__' => ['webapp.user-detail' => $status ? ['statusCode' => $status]
            : ['statusCode' => 0, 'userInfo' => ['user' => ['uniqueId' => 'mia', 'signature' => $bio], 'stats' => ['followerCount' => 1], 'statsV2' => ['followerCount' => '5000']]]]];

        return '<html><script id="__UNIVERSAL_DATA_FOR_REHYDRATION__" type="application/json">'.json_encode($data).'</script></html>';
    }

    private function account(): InfluencerSocial
    {
        return $this->creator->socials()->sole();
    }

    public function test_the_code_in_the_bio_proves_the_account(): void
    {
        $code = $this->getJson('/api/v1/account')->assertOk()->json('proof_code');
        $this->assertMatchesRegularExpression('/^[A-Z]{7}$/', $code);
        $this->assertNotSame($code, AccountProof::code($this->creator->id + 1));

        Http::fakeSequence('www.tiktok.com/*')
            ->push($this->page('Food and travel'))
            ->push($this->page('Food and travel '.strtolower($code)))
            ->whenEmpty(Http::response($this->page('')));
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk()->assertJsonPath('socials.0.proven', false)->assertJsonPath('socials.0.proof', 'missing');
        $this->assertNull($this->account()->proven_at);
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk()->assertJsonPath('socials.0.proven', true)->assertJsonPath('socials.0.proof', null);

        // The code may go now; asking again looks at nothing.
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk()->assertJsonPath('socials.0.proven', true);
        Http::assertSentCount(2);
        $this->getJson('/api/v1/profiles/'.$this->creator->user->username)->assertOk()->assertJsonPath('socials.0.proven', true);

        // Another handle is another account.
        $this->putJson('/api/v1/account/socials', ['socials' => [['platform' => 'tiktok', 'username' => 'someone.else']]])->assertOk()->assertJsonPath('socials.0.proven', false);
    }

    public function test_an_account_that_is_not_there_or_cannot_be_read_says_so(): void
    {
        Http::fakeSequence('www.tiktok.com/*')->push($this->page('', 10221))->push('<html>verify</html>')->whenEmpty(Http::response('<html>verify</html>'));
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk()->assertJsonPath('socials.0.proof', 'not_found');
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk()->assertJsonPath('socials.0.proof', 'unavailable');
        $this->postJson('/api/v1/account/socials/youtube/proof')->assertNotFound();

        // A check that never came back can be tried again.
        $this->account()->forceFill(['proof_status' => 'checking', 'proof_checked_at' => now()->subMinutes(5)])->save();
        $this->getJson('/api/v1/account')->assertJsonPath('socials.0.proof', 'unavailable');
    }

    public function test_twelve_tries_an_hour(): void
    {
        Http::fake(['www.tiktok.com/*' => Http::response($this->page('Nothing'))]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        for ($i = 0; $i < AccountProof::TRIES_PER_HOUR; $i++) {
            $this->postJson('/api/v1/account/socials/tiktok/proof')->assertOk();
        }
        $this->postJson('/api/v1/account/socials/tiktok/proof')->assertStatus(429)->assertJsonPath('error.code', 'too_many_attempts');
    }

    public function test_an_admin_marks_an_account_as_theirs_and_takes_it_back(): void
    {
        $this->app['auth']->forgetGuards();
        $admin = $this->makeUser('admin', ['account_status' => 1, 'admin_role' => 'owner']);
        $url = route('admin.users.socials.proven', [$this->creator->user, 'tiktok']);
        $this->actingAs($admin)->post($url)->assertSessionHas('admin_success');
        $this->assertNotNull($this->account()->proven_at);
        $this->actingAs($admin)->get(route('admin.users.edit', $this->creator->user))->assertOk()->assertSee('Shown to be theirs');
        $this->actingAs($admin)->post($url)->assertSessionHas('admin_success');
        $this->assertNull($this->account()->proven_at);
    }
}
