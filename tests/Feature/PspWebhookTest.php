<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Fare;
use App\Models\Payment;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PspWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FareSeeder::class);
    }

    private function createPayment(): Payment
    {
        $fare = Fare::first();

        $booking = Booking::create([
            'fare_id' => $fare->id,
            'reference' => 'TPK-ABC123',
            'status' => 'HELD',
            'base_price' => $fare->base_price,
            'taxes' => $fare->taxes,
            'total' => $fare->base_price + $fare->taxes,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '03001234567',
            'expires_at' => now()->addMinutes(20),
        ]);

        return Payment::create([
            'booking_id' => $booking->id,
            'idempotency_key' => 'payment-test',
            'request_hash' => hash('sha256', 'test'),
            'amount' => $booking->total,
            'status' => 'PENDING',
        ]);
    }

    private function signature(
        int $paymentId,
        string $pspReference,
        string $status,
        int $timestamp
    ): string {
        $payload = implode('|', [
            $paymentId,
            $pspReference,
            $status,
            $timestamp,
        ]);

        return hash_hmac(
            'sha256',
            $payload,
            config('services.psp.webhook_secret')
        );
    }

    public function test_valid_webhook_updates_payment(): void
    {
        $payment = $this->createPayment();

        $timestamp = now()->timestamp;
        $pspReference = 'PSP-ABC123';

        $response = $this->withHeader(
            'X-PSP-Signature',
            $this->signature(
                $payment->id,
                $pspReference,
                'succeeded',
                $timestamp
            )
        )->postJson('/api/webhooks/psp', [
            'payment_id' => $payment->id,
            'psp_reference' => $pspReference,
            'status' => 'succeeded',
            'timestamp' => $timestamp,
        ]);

        $response
            ->assertStatus(200)
            ->assertJson([
                'message' => 'Webhook processed.',
            ]);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'SUCCEEDED',
            'provider_reference' => $pspReference,
        ]);
    }

    public function test_webhook_without_signature_is_rejected(): void
    {
        $payment = $this->createPayment();

        $response = $this->postJson('/api/webhooks/psp', [
            'payment_id' => $payment->id,
            'psp_reference' => 'PSP-ABC123',
            'status' => 'succeeded',
            'timestamp' => now()->timestamp,
        ]);

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Webhook signature required.',
            ]);
    }

    public function test_webhook_with_invalid_signature_is_rejected(): void
    {
        $payment = $this->createPayment();

        $response = $this->withHeader(
            'X-PSP-Signature',
            'invalid-signature'
        )->postJson('/api/webhooks/psp', [
            'payment_id' => $payment->id,
            'psp_reference' => 'PSP-ABC123',
            'status' => 'succeeded',
            'timestamp' => now()->timestamp,
        ]);

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid webhook signature.',
            ]);
    }

    public function test_old_webhook_is_rejected(): void
    {
        $payment = $this->createPayment();

        $timestamp = now()->subMinutes(10)->timestamp;
        $pspReference = 'PSP-ABC123';

        $response = $this->withHeader(
            'X-PSP-Signature',
            $this->signature(
                $payment->id,
                $pspReference,
                'succeeded',
                $timestamp
            )
        )->postJson('/api/webhooks/psp', [
            'payment_id' => $payment->id,
            'psp_reference' => $pspReference,
            'status' => 'succeeded',
            'timestamp' => $timestamp,
        ]);

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Webhook timestamp is invalid.',
            ]);
    }

    public function test_duplicate_successful_webhook_is_safe(): void
    {
        $payment = $this->createPayment();

        $timestamp = now()->timestamp;
        $pspReference = 'PSP-ABC123';

        $signature = $this->signature(
            $payment->id,
            $pspReference,
            'succeeded',
            $timestamp
        );

        $payload = [
            'payment_id' => $payment->id,
            'psp_reference' => $pspReference,
            'status' => 'succeeded',
            'timestamp' => $timestamp,
        ];

        $this->withHeader(
            'X-PSP-Signature',
            $signature
        )->postJson('/api/webhooks/psp', $payload)
            ->assertStatus(200);

        $this->withHeader(
            'X-PSP-Signature',
            $signature
        )->postJson('/api/webhooks/psp', $payload)
            ->assertStatus(200);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'SUCCEEDED',
        ]);
    }

    public function test_successful_payment_calls_airline_and_issues_booking(): void
{
    Http::fake([
        config('services.airline.url') . '/*' => Http::response([
            'status' => 'confirmed',
            'booking_reference' => 'TPK-ABC123',
            'pnr' => 'ABC123',
        ], 201),
    ]);

    $booking = $this->createBooking();

    $payment = Payment::create([
        'booking_id' => $booking->id,
        'idempotency_key' => 'payment-001',
        'request_hash' => hash(
            'sha256',
            json_encode([
                'payment_method' => 'card',
            ])
        ),
        'amount' => $booking->total,
        'status' => 'PENDING',
    ]);

    $timestamp = now()->timestamp;

    $payload = [
        'payment_id' => $payment->id,
        'psp_reference' => 'PSP-ABC123',
        'status' => 'succeeded',
        'timestamp' => $timestamp,
    ];

    $signaturePayload = implode('|', [
        $payload['payment_id'],
        $payload['psp_reference'],
        $payload['status'],
        $payload['timestamp'],
    ]);

    $signature = hash_hmac(
        'sha256',
        $signaturePayload,
        config('services.psp.webhook_secret')
    );

 $response = $this
    ->withHeader('X-PSP-Signature', $signature)
    ->postJson('/api/webhooks/psp', $payload);

    $response->assertStatus(200);

    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'status' => 'SUCCEEDED',
        'provider_reference' => 'PSP-ABC123',
    ]);

    $this->assertDatabaseHas('bookings', [
        'id' => $booking->id,
        'status' => 'ISSUED',
        'pnr' => 'ABC123',
    ]);

    Http::assertSent(function ($request) use ($booking) {
        return $request->url() ===
            rtrim(config('services.airline.url'), '/') .
            '/api/airline/bookings'
            && $request['booking_reference'] === $booking->reference
            && $request['passenger_name'] === $booking->customer_name;
    });
}
private function createBooking(): Booking
{
    $fare = Fare::first();

    return Booking::create([
        'fare_id' => $fare->id,
        'reference' => 'TPK-ABC123',
        'status' => 'HELD',
        'base_price' => $fare->base_price,
        'taxes' => $fare->taxes,
        'total' => $fare->base_price + $fare->taxes,
        'customer_name' => 'John Doe',
        'customer_email' => 'john@example.com',
        'customer_phone' => '03001234567',
        'expires_at' => now()->addMinutes(20),
    ]);
}


public function test_payment_after_hold_expiry_requires_refund_and_does_not_issue_ticket(): void
{
    \Illuminate\Support\Facades\Http::fake();

    $payment = $this->createPayment();

    $booking = $payment->booking;

    $booking->update([
        'expires_at' => now()->subMinute(),
    ]);

    $timestamp = now()->timestamp;

    $payload = [
        'payment_id' => $payment->id,
        'psp_reference' => 'PSP-LATE123',
        'status' => 'succeeded',
        'timestamp' => $timestamp,
    ];

    $signaturePayload = implode('|', [
        $payload['payment_id'],
        $payload['psp_reference'],
        $payload['status'],
        $payload['timestamp'],
    ]);

    $signature = hash_hmac(
        'sha256',
        $signaturePayload,
        config('services.psp.webhook_secret')
    );

    $response = $this
        ->withHeader('X-PSP-Signature', $signature)
        ->postJson('/api/webhooks/psp', $payload);

    $response
        ->assertStatus(200)
        ->assertJson([
            'message' =>
                'Payment succeeded after hold expiry; refund required.',
        ]);

    $this->assertDatabaseHas('payments', [
        'id' => $payment->id,
        'status' => 'REFUND_REQUIRED',
        'refund_amount' => $booking->total,
    ]);

    $this->assertDatabaseHas('bookings', [
        'id' => $booking->id,
        'status' => 'EXPIRED',
    ]);

    Http::assertNothingSent();
}
}