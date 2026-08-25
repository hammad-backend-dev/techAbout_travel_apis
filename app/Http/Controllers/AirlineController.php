<?php

namespace App\Http\Controllers;

use App\Models\AirlineBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AirlineController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (!$request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => 'Idempotency-Key header is required.',
            ], 400);
        }

        $idempotencyKey = $request->header('Idempotency-Key');

        if (!$idempotencyKey) {
            return response()->json([
                'message' => 'Idempotency-Key header is required.',
            ], 400);
        }

        $validated = $request->validate([
            'booking_reference' => [
                'required',
                'string',
            ],
            'passenger_name' => [
                'required',
                'string',
            ],
        ]);

        /*
         * Airline simulation.
         *
         * slow = sleep for 6 seconds.
         * Our Travel API uses a 3-second timeout.
         */
        if (config('services.airline.mode') === 'slow') {
            sleep(6);
        }

        /*
         * Flaky mode simulates an airline failure.
         */
        if (config('services.airline.mode') === 'flaky') {
            return response()->json([
                'message' => 'Airline temporarily unavailable.',
            ], 503);
        }

        /*
         * Idempotency:
         *
         * If the same request reaches the airline again,
         * return the original PNR instead of creating another booking.
         */
        $existing = AirlineBooking::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return response()->json([
                'status' => 'confirmed',
                'booking_reference' => $existing->booking_reference,
                'pnr' => $existing->pnr,
            ], 201);
        }

        $airlineBooking = DB::transaction(function () use (
            $idempotencyKey,
            $validated
        ) {
            /*
             * The unique index protects us if two identical
             * requests arrive at exactly the same time.
             */
            $existing = AirlineBooking::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return AirlineBooking::create([
                'idempotency_key' => $idempotencyKey,
                'booking_reference' => $validated['booking_reference'],
                'passenger_name' => $validated['passenger_name'],
                'pnr' => Str::upper(Str::random(6)),
            ]);
        });

        return response()->json([
            'status' => 'confirmed',
            'booking_reference' => $airlineBooking->booking_reference,
            'pnr' => $airlineBooking->pnr,
        ], 201);
    }
}