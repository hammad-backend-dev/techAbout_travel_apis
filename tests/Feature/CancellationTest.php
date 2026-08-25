<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Fare;
use App\Models\PartnerApiKey;
use App\Models\Payment;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CancellationTest extends TestCase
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
            'scopes' => ['booking:create'],
        ]);

        $this->seed(FareSeeder::class);
    }

    private function createBooking(): array
    {
        $fare = Fare::first();

        $response = $this
            ->withToken($this->plainKey)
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
            'fare_id' => $fare->id,
        ];
    }

    public function test_held_booking_can_be_cancelled(): void
    {
        $booking = $this->createBooking();

        $before = Fare::find($booking['fare_id'])->seats_left;

        $response = $this
            ->withToken($booking['token'])
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/cancel'
            );

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'status' => 'CANCELLED',
                    'refund_amount' => 0,
                ],
            ]);

        $this->assertEquals(
            $before + 1,
            Fare::find($booking['fare_id'])->seats_left
        );
    }

    public function test_pending_payment_can_be_cancelled(): void
    {
        $booking = $this->createBooking();

        Payment::create([
            'booking_id' => Booking::where(
                'reference',
                $booking['reference']
            )->value('id'),
            'idempotency_key' => 'payment-cancel-test',
            'request_hash' => hash('sha256', 'test'),
            'amount' => $booking['total'],
            'status' => 'PENDING',
        ]);

        $response = $this
            ->withToken($booking['token'])
            ->postJson(
                '/api/bookings/' . $booking['reference'] . '/cancel'
            );

        $response
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.refund_amount', 0);
    }

    public function test_non_refundable_booking_has_zero_refund(): void
    {
        $fare = Fare::where('refundable', false)->first();

        $response = $this
            ->withToken($this->plainKey)
            ->postJson('/api/holds', [
                'fare_id' => $fare->id,
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'customer_phone' => '03001234567',
            ]);

        $token = $response->json('data.customer_token');
        $reference = $response->json('data.reference');

        $response = $this
            ->withToken($token)
            ->postJson('/api/bookings/' . $reference . '/cancel');

        $response
            ->assertStatus(200)
            ->assertJsonPath('data.refund_amount', 0);
    }
}