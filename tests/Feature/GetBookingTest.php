<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CustomerToken;
use App\Models\PartnerApiKey;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GetBookingTest extends TestCase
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

    private function createBooking(): array
    {
        $fare = \App\Models\Fare::first();

        $response = $this->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ])
            ->assertStatus(201);

        return [
            'reference' => $response->json('data.reference'),
            'token' => $response->json('data.customer_token'),
        ];
    }

    public function test_customer_can_get_their_booking(): void
    {
        $booking = $this->createBooking();

        $response = $this->withToken($booking['token'])
            ->getJson('/api/bookings/' . $booking['reference']);

        $response
            ->assertStatus(200)
            ->assertJsonPath(
                'data.reference',
                $booking['reference']
            )
            ->assertJsonPath(
                'data.status',
                'HELD'
            );
    }

public function test_booking_requires_customer_token(): void
{
    $booking = $this->createBooking();

    $response = $this->getJson(
        '/api/bookings/' . $booking['reference']
    );

    dump($response->json());

    $response->assertStatus(401);
}

    public function test_invalid_customer_token_returns_401(): void
    {
        $booking = $this->createBooking();

        $response = $this->withToken('invalid-token')
            ->getJson('/api/bookings/' . $booking['reference']);

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid customer token.',
            ]);
    }

    public function test_customer_cannot_access_another_booking(): void
    {
        $firstBooking = $this->createBooking();
        $secondBooking = $this->createBooking();

        $response = $this->withToken($firstBooking['token'])
            ->getJson('/api/bookings/' . $secondBooking['reference']);

        $response
            ->assertStatus(404)
            ->assertJson([
                'message' => 'Booking not found.',
            ]);
    }

    public function test_expired_customer_token_returns_401(): void
    {
        $booking = $this->createBooking();

        $customerToken = CustomerToken::where(
            'token',
            $booking['token']
        )->first();

        $customerToken->update([
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->withToken($booking['token'])
            ->getJson('/api/bookings/' . $booking['reference']);

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Customer token has expired.',
            ]);
    }

    public function test_nonexistent_booking_returns_404(): void
    {
        $booking = $this->createBooking();

        $response = $this->withToken($booking['token'])
            ->getJson('/api/bookings/TPK-NOTFOUND');

        $response
            ->assertStatus(404)
            ->assertJson([
                'message' => 'Booking not found.',
            ]);
    }
}