<?php

namespace Tests\Feature;

use App\Models\Fare;
use App\Models\PartnerApiKey;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateHoldTest extends TestCase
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
            'booking:create',
        ],
    ]);

    $this->seed(FareSeeder::class);
}

public function test_hold_requires_customer_information(): void
{
    $fare = Fare::first();

    $response = $this->withToken($this->plainKey)
        ->postJson('/api/holds', [
            'fare_id' => $fare->id,
        ]);

    $response->assertStatus(422);

    $response->assertJsonValidationErrors([
        'customer_name',
        'customer_email',
        'customer_phone',
    ]);
}

    public function test_customer_can_create_a_hold(): void
    {
        $fare = Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ]);

        $response
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'HELD');

        $this->assertDatabaseHas('bookings', [
            'fare_id' => $fare->id,
            'status' => 'HELD',
        ]);
    }

    public function test_creating_hold_decreases_available_seats(): void
    {
        $fare = Fare::first();

        $originalSeats = $fare->seats_left;

        $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('fares', [
            'id' => $fare->id,
            'seats_left' => $originalSeats - 1,
        ]);
    }

    public function test_hold_snapshots_the_fare_price(): void
    {
        $fare = Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        $booking = \App\Models\Booking::first();

        $this->assertSame($fare->base_price, $booking->base_price);
        $this->assertSame($fare->taxes, $booking->taxes);
        $this->assertSame(
            $fare->base_price + $fare->taxes,
            $booking->total
        );

        $response->assertJsonPath(
            'data.total',
            $fare->base_price + $fare->taxes
        );
    }

    public function test_hold_reference_has_required_format(): void
    {
        $fare = Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        $reference = $response->json('data.reference');

        $this->assertMatchesRegularExpression(
            '/^TPK-[A-Z0-9]{6}$/',
            $reference
        );
    }

    public function test_hold_expires_in_twenty_minutes(): void
    {
        $this->travelTo(now());

        $fare = Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        $expiresAt = $response->json('data.expires_at');

    $this->assertEquals(
    now()->addMinutes(20)->timestamp,
    \Carbon\Carbon::parse($expiresAt)->timestamp
);

        $this->travelBack();
    }

    public function test_cannot_create_hold_when_no_seats_are_available(): void
    {
        $fare = Fare::first();

        $fare->update([
            'seats_left' => 0,
        ]);

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ]);

        $response
            ->assertStatus(409)
            ->assertJson([
                'message' => 'No seats available.',
            ]);
    }

    public function test_customer_token_is_created_for_the_booking(): void
    {
        $fare = Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        $this->assertDatabaseCount('customer_tokens', 1);

        $this->assertNotEmpty(
            $response->json('data.customer_token')
        );
    }
    
}