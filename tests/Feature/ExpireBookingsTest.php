<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Fare;
use Database\Seeders\FareSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpireBookingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_hold_releases_seat(): void
    {
        $this->seed(FareSeeder::class);

        $fare = Fare::first();

        $originalSeats = $fare->seats_left;

        $booking = Booking::create([
            'fare_id' => $fare->id,
            'reference' => 'TPK-EXP123',
            'status' => 'HELD',
            'base_price' => $fare->base_price,
            'taxes' => $fare->taxes,
            'total' => $fare->base_price + $fare->taxes,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '03001234567',
            'expires_at' => now()->subMinute(),
        ]);

        $fare->decrement('seats_left');

        $this->artisan('bookings:expire')
            ->assertExitCode(0);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'EXPIRED',
        ]);

        $this->assertDatabaseHas('fares', [
            'id' => $fare->id,
            'seats_left' => $originalSeats,
        ]);
    }

    public function test_unexpired_hold_is_not_expired(): void
    {
        $this->seed(FareSeeder::class);

        $fare = Fare::first();

        $booking = Booking::create([
            'fare_id' => $fare->id,
            'reference' => 'TPK-LIVE123',
            'status' => 'HELD',
            'base_price' => $fare->base_price,
            'taxes' => $fare->taxes,
            'total' => $fare->base_price + $fare->taxes,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '03001234567',
            'expires_at' => now()->addMinutes(20),
        ]);

        $this->artisan('bookings:expire')
            ->assertExitCode(0);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'HELD',
        ]);
    }
}