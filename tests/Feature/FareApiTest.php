<?php

namespace Tests\Feature;

use App\Models\PartnerApiKey;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FareApiTest extends TestCase
{
    use RefreshDatabase;

private string $plainKey;

    protected function setUp(): void
    {
        parent::setUp();

$this->plainKey = config('services.partner.key');

        PartnerApiKey::create([
            'name' => 'Test Partner',
            'key_hash' => Hash::make($this->plainKey),
            'scopes' => [
                'fare:read',
            ],
        ]);

        $this->seed(FareSeeder::class);
    }

    public function test_authenticated_partner_can_get_fares(): void
    {
        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $response
            ->assertStatus(200)
            ->assertJsonCount(6, 'data');
    }

    public function test_fare_response_contains_required_fields(): void
    {
        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'origin',
                        'destination',
                        'flight_number',
                        'base_price',
                        'taxes',
                        'total',
                        'seats_left',
                        'refundable',
                        'fare_rules',
                    ],
                ],
            ]);
    }

    public function test_fare_total_is_base_price_plus_taxes(): void
    {
        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $fare = $response->json('data.0');

        $this->assertSame(
            $fare['base_price'] + $fare['taxes'],
            $fare['total']
        );
    }

    public function test_fares_require_authentication(): void
    {
        $response = $this->getJson('/api/fares');

        $response->assertStatus(401);
    }

    public function test_fares_require_read_scope(): void
    {
        PartnerApiKey::first()->update([
            'scopes' => [],
        ]);

        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $response->assertStatus(403);
    }
}