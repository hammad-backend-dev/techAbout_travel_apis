<?php

namespace Tests\Feature;

use App\Models\Fare;
use App\Models\PartnerApiKey;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StartPaymentTest extends TestCase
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
        $fare = Fare::first();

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
            'total' => $response->json('data.total'),
        ];
    }

public function test_customer_can_start_payment(): void
{
    Http::fake([
        config('services.psp.url') . '/*' => Http::response([
            'status' => 'accepted',
            'psp_reference' => 'PSP-ABC123',
        ], 202),
    ]);

    $booking = $this->createBooking();

    $response = $this->withToken($booking['token'])
        ->withHeader('Idempotency-Key', 'payment-001')
        ->postJson(
            '/api/bookings/' . $booking['reference'] . '/payment',
            [
                'payment_method' => 'card',
            ]
        );

    $response
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.amount', $booking['total'])
        ->assertJsonPath('data.psp_reference', 'PSP-ABC123');

 $this->assertDatabaseHas('payments', [
    'status' => 'PENDING',
    'amount' => $booking['total'],
    'provider_reference' => 'PSP-ABC123',
]);
}

    public function test_idempotency_key_is_required(): void
    {
        $booking = $this->createBooking();

        $response = $this->withToken($booking['token'])
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'card',
                ]
            );

        $response
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Idempotency-Key header is required.',
            ]);
    }

    public function test_reusing_same_idempotency_key_returns_original_payment(): void
    {
        $booking = $this->createBooking();

        $first = $this->withToken($booking['token'])
            ->withHeader('Idempotency-Key', 'payment-001')
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'card',
                ]
            )
            ->assertStatus(202);

        $second = $this->withToken($booking['token'])
            ->withHeader('Idempotency-Key', 'payment-001')
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'card',
                ]
            )
            ->assertStatus(200);

        $this->assertSame(
            $first->json('data.payment_id'),
            $second->json('data.payment_id')
        );

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_same_idempotency_key_with_different_body_is_rejected(): void
    {
        $booking = $this->createBooking();

        $this->withToken($booking['token'])
            ->withHeader('Idempotency-Key', 'payment-001')
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'card',
                ]
            )
            ->assertStatus(202);

        $response = $this->withToken($booking['token'])
            ->withHeader('Idempotency-Key', 'payment-001')
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'bank',
                ]
            );

        $response
            ->assertStatus(409)
            ->assertJson([
                'message' => 'Idempotency-Key was already used with a different request.',
            ]);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_payment_uses_booking_snapshot_amount(): void
    {
        $booking = $this->createBooking();

        $response = $this->withToken($booking['token'])
            ->withHeader('Idempotency-Key', 'payment-001')
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/payment',
                [
                    'payment_method' => 'card',
                ]
            );

        $response
            ->assertStatus(202)
            ->assertJsonPath('data.amount', $booking['total']);
    }

 public function test_payment_is_rejected_after_hold_expiry(): void
{
    $booking = $this->createBooking();

    \App\Models\Booking::where(
        'reference',
        $booking['reference']
    )->update([
        'expires_at' => now()->subMinute(),
    ]);

    $response = $this
        ->withToken($booking['token'])
        ->withHeader('Idempotency-Key', 'expired-payment')
        ->postJson(
            '/api/bookings/' . $booking['reference'] . '/payment',
            [
                'payment_method' => 'card',
            ]
        );

    $response
        ->assertStatus(409)
        ->assertJson([
            'message' => 'Booking hold has expired.',
        ]);
}
}