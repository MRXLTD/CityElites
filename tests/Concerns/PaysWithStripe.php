<?php

namespace Tests\Concerns;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Currency;
use App\Domain\Billing\FakeStripe;
use App\Domain\Billing\Period;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanGrant;
use App\Domain\Billing\Plans;
use App\Domain\Billing\Stripe;
use App\Domain\Billing\StripeSetup;
use App\Models\BrandProfile;
use App\Services\EnvFileService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/** An account at Stripe that isn't there, connected as an admin would do it. */
trait PaysWithStripe
{
    protected FakeStripe $stripe;

    protected string $envFile;

    protected function connectStripe(): void
    {
        Cache::forget('fake-stripe');
        $this->app->instance(Stripe::class, $this->stripe = new FakeStripe);
        $this->envFile = storage_path('framework/testing/plans-'.getmypid().'.env');
        File::ensureDirectoryExists(dirname($this->envFile));
        File::put($this->envFile, "APP_KEY=base64:abc\nDB_DATABASE=influencer_testing\n");
        $this->beforeApplicationDestroyed(function () {
            File::delete($this->envFile);
            File::deleteDirectory($this->envFile.'-backups');
        });
        $this->app->instance(EnvFileService::class, new EnvFileService($this->envFile, $this->envFile.'-backups'));
        app(StripeSetup::class)->connect('sk_test_abc');
    }

    protected function plan(string $slug): Plan
    {
        return Plan::query()->where('slug', $slug)->firstOrFail();
    }

    /** Out of its free months. */
    protected function withoutFreeTime(BrandProfile $brand): BrandProfile
    {
        PlanGrant::query()->where('brand_profile_id', $brand->id)->delete();

        return $brand;
    }

    /** As if they had gone to the page and paid there. */
    protected function subscribe(BrandProfile $brand, string $slug, ?Currency $in = null, Period $by = Period::Month): void
    {
        app(Billing::class)->checkout($brand, $this->plan($slug), $in, $by);
        app(Billing::class)->sync($brand);
    }

    /** An event as Stripe sends it. @param array<string, mixed> $object */
    protected function stripeSays(string $type, array $object, ?string $id = null): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => $id ?? 'evt_'.uniqid(), 'type' => $type, 'livemode' => false, 'data' => ['object' => $object]]);
        $at = time();
        $this->call('POST', '/api/v1/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", 'whsec_test'),
        ], $body)->assertOk();
    }

    /** @return array<string, mixed> */
    protected function invoice(BrandProfile $brand, int $cents = 9900, string $status = 'paid'): array
    {
        return [
            'id' => 'in_'.uniqid(), 'object' => 'invoice', 'customer' => Plans::subscription($brand)->stripe_customer_id, 'number' => 'CE-0001', 'status' => $status,
            'total' => $cents, 'amount_paid' => $status === 'paid' ? $cents : 0, 'currency' => 'eur', 'created' => now()->timestamp, 'customer_email' => 'books@example.test',
            'hosted_invoice_url' => 'https://invoice.stripe.test/i/1', 'invoice_pdf' => 'https://invoice.stripe.test/i/1.pdf',
        ];
    }
}
