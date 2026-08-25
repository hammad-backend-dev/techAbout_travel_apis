<?php

namespace Database\Seeders;

use App\Models\Fare;
use Illuminate\Database\Seeder;

class FareSeeder extends Seeder
{
    public function run(): void
    {
        Fare::create([
            'origin' => 'LHE',
            'destination' => 'KHI',
            'flight_number' => 'TP101',
            'base_price' => 700000,
            'taxes' => 80000,
            'seats_left' => 5,
            'refundable' => true,
            'fare_rules' => 'Refundable with applicable cancellation charges.',
        ]);

        Fare::create([
            'origin' => 'LHE',
            'destination' => 'KHI',
            'flight_number' => 'TP102',
            'base_price' => 600000,
            'taxes' => 70000,
            'seats_left' => 3,
            'refundable' => false,
            'fare_rules' => 'Non-refundable.',
        ]);

        Fare::create([
            'origin' => 'KHI',
            'destination' => 'DXB',
            'flight_number' => 'TP201',
            'base_price' => 800000,
            'taxes' => 120000,
            'seats_left' => 4,
            'refundable' => true,
            'fare_rules' => 'Refundable before departure with applicable charges.',
        ]);

        Fare::create([
            'origin' => 'KHI',
            'destination' => 'DXB',
            'flight_number' => 'TP202',
            'base_price' => 750000,
            'taxes' => 110000,
            'seats_left' => 2,
            'refundable' => false,
            'fare_rules' => 'Non-refundable.',
        ]);

        Fare::create([
            'origin' => 'ISB',
            'destination' => 'JED',
            'flight_number' => 'TP301',
            'base_price' => 900000,
            'taxes' => 150000,
            'seats_left' => 1,
            'refundable' => true,
            'fare_rules' => 'Refundable with applicable cancellation charges.',
        ]);

        Fare::create([
            'origin' => 'ISB',
            'destination' => 'JED',
            'flight_number' => 'TP302',
            'base_price' => 850000,
            'taxes' => 140000,
            'seats_left' => 6,
            'refundable' => false,
            'fare_rules' => 'Non-refundable.',
        ]);
    }
}