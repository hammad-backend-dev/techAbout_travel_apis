<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerToken;
use App\Models\Fare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HoldController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fare_id' => ['required', 'integer', 'exists:fares,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:30'],
        ]);

        $result = DB::transaction(function () use ($validated) {
            
            // Lock the fare row so two requests cannot
            // modify the same seat count at the same time.
            $fare = Fare::query()
                ->where('id', $validated['fare_id'])
                ->lockForUpdate()
                ->first();

            if ($fare->seats_left < 1) {
                abort(409, 'No seats available.');
            }

            $basePrice = $fare->base_price;
            $taxes = $fare->taxes;
            $total = $basePrice + $taxes;

            $fare->decrement('seats_left');

            $booking = Booking::create([
                'fare_id' => $fare->id,
                'reference' => $this->generateReference(),
                'status' => 'HELD',
                'base_price' => $basePrice,
                'taxes' => $taxes,
                'total' => $total,
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'],
                'customer_phone' => $validated['customer_phone'],
                'expires_at' => now()->addMinutes(20),
            ]);

            $customerToken = Str::random(64);

            CustomerToken::create([
                'booking_id' => $booking->id,
                'token' => $customerToken,
                'expires_at' => now()->addHours(24),
            ]);

            return [
                'booking' => $booking,
                'customer_token' => $customerToken,
            ];
        });

        return response()->json([
            'data' => [
                'reference' => $result['booking']->reference,
                'status' => $result['booking']->status,
                'base_price' => $result['booking']->base_price,
                'taxes' => $result['booking']->taxes,
                'total' => $result['booking']->total,
                'expires_at' => $result['booking']->expires_at,
                'customer_token' => $result['customer_token'],
            ],
        ], 201);
    }

    private function generateReference(): string
    {
        do {
            $reference = 'TPK-' . Str::upper(Str::random(6));
        } while (Booking::where('reference', $reference)->exists());

        return $reference;
    }
}