<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AirlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_airline_accepts_booking(): void
    {
      $response = $this
    ->withHeader('Idempotency-Key', 'airline-test-001')
        ->postJson('/api/airline/bookings', [
                'booking_reference' => 'TPK-ABC123',
                'passenger_name' => 'John Doe',
        ]);

        $response
            ->assertStatus(201)
            ->assertJson([
                'status' => 'confirmed',
                'booking_reference' => 'TPK-ABC123',
            ]);

        $this->assertNotEmpty(
            $response->json('pnr')
        );
    }

    public function test_airline_requires_booking_information(): void
    {
$response = $this
    ->withHeader('Idempotency-Key', 'airline-test-001')
    ->postJson('/api/airline/bookings', []);
        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'booking_reference',
                'passenger_name',
            ]);
    }

    public function test_duplicate_airline_request_returns_same_pnr(): void
{
    $payload = [
        'booking_reference' => 'TPK-ABC123',
        'passenger_name' => 'John Doe',
    ];

    $first = $this
        ->withHeader('Idempotency-Key', 'booking-123')
        ->postJson('/api/airline/bookings', $payload);

    $second = $this
        ->withHeader('Idempotency-Key', 'booking-123')
        ->postJson('/api/airline/bookings', $payload);

    $first->assertStatus(201);
    $second->assertStatus(201);

    $this->assertSame(
        $first->json('pnr'),
        $second->json('pnr')
    );
}

public function test_airline_requires_idempotency_key(): void
{
    $response = $this->postJson('/api/airline/bookings', [
        'booking_reference' => 'TPK-ABC123',
        'passenger_name' => 'John Doe',
    ]);

    $response
        ->assertStatus(400)
        ->assertJson([
            'message' => 'Idempotency-Key header is required.',
        ]);
}

public function test_airline_can_be_forced_to_slow_mode(): void
{
    config([
        'services.airline.mode' => 'slow',
    ]);

    $response = $this
        ->withHeader('Idempotency-Key', 'slow-airline-001')
        ->postJson('/api/airline/bookings', [
            'booking_reference' => 'TPK-SLOW01',
            'passenger_name' => 'John Doe',
        ]);

    $response->assertStatus(201);
}

public function test_airline_can_be_forced_to_fail(): void
{
    config([
        'services.airline.mode' => 'flaky',
    ]);

    $response = $this
        ->withHeader('Idempotency-Key', 'flaky-airline-001')
        ->postJson('/api/airline/bookings', [
            'booking_reference' => 'TPK-FLAKY1',
            'passenger_name' => 'John Doe',
        ]);

    $response->assertStatus(503);
}
}