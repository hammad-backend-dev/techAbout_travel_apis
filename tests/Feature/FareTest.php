<?php

namespace Tests\Feature;

use App\Models\Fare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FareTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_contains_six_fares(): void
    {
        $this->seed();

        $this->assertDatabaseCount('fares', 6);
    }

    public function test_required_routes_exist(): void
    {
        $this->seed();

        $this->assertDatabaseHas('fares', [
            'origin' => 'LHE',
            'destination' => 'KHI',
        ]);

        $this->assertDatabaseHas('fares', [
            'origin' => 'KHI',
            'destination' => 'DXB',
        ]);

        $this->assertDatabaseHas('fares', [
            'origin' => 'ISB',
            'destination' => 'JED',
        ]);
    }

    public function test_at_least_one_fare_has_one_seat_left(): void
    {
        $this->seed();

        $this->assertDatabaseHas('fares', [
            'seats_left' => 1,
        ]);
    }

    public function test_two_fares_are_non_refundable(): void
    {
        $this->seed();

        $this->assertGreaterThanOrEqual(
            2,
            Fare::where('refundable', false)->count()
        );
    }

    public function test_money_is_stored_as_integer_paisa(): void
    {
        $this->seed();

        $fare = Fare::first();

        $this->assertIsInt($fare->base_price);
        $this->assertIsInt($fare->taxes);
    }
}