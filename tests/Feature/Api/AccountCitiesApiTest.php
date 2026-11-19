<?php

namespace Tests\Feature\Api;

use App\Models\InfluencerProfile;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class AccountCitiesApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private InfluencerProfile $creator;

    /** @var array<string, Location> */
    private array $cities = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['Riga', 'Latvia', 'LV', 56.95, 24.11, 600000], ['Rimini', 'Italy', 'IT', 44.06, 12.57, 150000], ['Lisbon', 'Portugal', 'PT', 38.72, -9.14, 500000], ['Porto', 'Portugal', 'PT', 41.15, -8.61, 230000]] as [$name, $country, $cc, $lat, $lng, $pop]) {
            $this->cities[$name] = Location::query()->create(['name' => $name, 'country' => $country, 'country_code' => $cc, 'latitude' => $lat, 'longitude' => $lng, 'population' => $pop]);
        }
        $this->creator = $this->makeInfluencer();
        Sanctum::actingAs($this->creator->user);
    }

    public function test_search_by_name_prefix_largest_first(): void
    {
        $this->getJson('/api/v1/account/cities/search?q=r')->assertStatus(422);
        $this->getJson('/api/v1/account/cities/search?q=ri')->assertOk()
            ->assertJsonPath('data.0.name', 'Riga')->assertJsonPath('data.0.country', 'Latvia')
            ->assertJsonPath('data.1.name', 'Rimini')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/account/cities/search?q=%25%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_one_to_three_cities_in_order_and_the_first_is_home(): void
    {
        $ids = fn (string ...$names) => array_map(fn ($n) => $this->cities[$n]->id, $names);

        $this->putJson('/api/v1/account/cities', ['ids' => []])->assertStatus(422);
        $this->putJson('/api/v1/account/cities', ['ids' => $ids('Riga', 'Lisbon', 'Porto', 'Rimini')])->assertStatus(422);
        $this->putJson('/api/v1/account/cities', ['ids' => [999999]])->assertStatus(422);

        $this->putJson('/api/v1/account/cities', ['ids' => $ids('Lisbon', 'Riga')])->assertOk()
            ->assertJsonPath('cities.0.name', 'Lisbon')->assertJsonPath('cities.1.name', 'Riga')->assertJsonPath('max_cities', 3);
        $this->getJson('/api/v1/me')->assertJsonPath('home.city', 'Lisbon');
        $this->getJson('/api/v1/account')->assertJsonCount(2, 'cities');
    }

    public function test_cities_are_for_creators(): void
    {
        Sanctum::actingAs($this->makeBrand()->user);
        $this->getJson('/api/v1/account/cities/search?q=ri')->assertForbidden();
        $this->putJson('/api/v1/account/cities', ['ids' => [$this->cities['Riga']->id]])->assertForbidden();
    }
}
