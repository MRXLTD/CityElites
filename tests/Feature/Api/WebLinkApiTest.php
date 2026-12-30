<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** From the iPhone app to the website's plan page, already signed in. */
class WebLinkApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_brand_gets_an_address_that_signs_in_once_and_briefly(): void
    {
        config(['services.ios.url_schemes' => 'elites']);
        $brand = $this->makeBrand()->user;
        Sanctum::actingAs($brand);
        $url = $this->postJson(route('api.v1.house.plan.website'), ['app_scheme' => 'elites'])->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(['to' => '/settings/plan', 'app' => 'elites'], $query);
        $token = basename((string) parse_url($url, PHP_URL_PATH));

        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.v1.auth.login-link'), ['token' => $token, 'device_name' => 'test'])->assertOk()->assertJsonPath('user.email', $brand->email);
        $this->postJson(route('api.v1.auth.login-link'), ['token' => $token, 'device_name' => 'test'])->assertStatus(422);

        Sanctum::actingAs($brand);
        $late = $this->postJson(route('api.v1.house.plan.website'), ['app_scheme' => 'other'])->assertOk()->json('url');
        $this->assertStringNotContainsString('other', $late);
        $this->travel(3)->minutes();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.v1.auth.login-link'), ['token' => basename((string) parse_url($late, PHP_URL_PATH)), 'device_name' => 'test'])->assertStatus(422);
    }

    public function test_creators_and_guests_have_none(): void
    {
        $this->postJson(route('api.v1.house.plan.website'))->assertUnauthorized();
        Sanctum::actingAs($this->makeInfluencer()->user);
        $this->postJson(route('api.v1.house.plan.website'))->assertForbidden();
    }
}
