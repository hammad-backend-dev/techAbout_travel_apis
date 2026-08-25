<?php

namespace Tests\Feature;

use Tests\TestCase;

class AirlineTest extends TestCase
{
    public function test_airline_accepts_booking(): void
    {
        $response = $this->postJson('/api/airline/bookings', [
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
        $response = $this->postJson('/api/airline/bookings', []);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'booking_reference',
                'passenger_name',
            ]);
    }
}