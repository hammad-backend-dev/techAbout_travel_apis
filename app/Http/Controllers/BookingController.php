<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function show(Request $request, string $reference): JsonResponse
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'message' => 'Customer token required.',
            ], 401);
        }

        $customerToken = CustomerToken::query()
            ->where('token', $token)
            ->first();

        if (!$customerToken) {
            return response()->json([
                'message' => 'Invalid customer token.',
            ], 401);
        }

        if ($customerToken->expires_at->isPast()) {
            return response()->json([
                'message' => 'Customer token has expired.',
            ], 401);
        }

        $booking = Booking::query()
            ->where('reference', $reference)
            ->first();

        if (!$booking) {
            return response()->json([
                'message' => 'Booking not found.',
            ], 404);
        }

        /*
         * A customer token belongs to exactly one booking.
         *
         * If the customer tries to access another booking,
         * return 404 instead of revealing that booking exists.
         */
        if ($customerToken->booking_id !== $booking->id) {
            return response()->json([
                'message' => 'Booking not found.',
            ], 404);
        }

        return response()->json([
            'data' => [
                'reference' => $booking->reference,
                'status' => $booking->status,
                'fare_id' => $booking->fare_id,
                'base_price' => $booking->base_price,
                'taxes' => $booking->taxes,
                'total' => $booking->total,
                'customer_name' => $booking->customer_name,
                'customer_email' => $booking->customer_email,
                'customer_phone' => $booking->customer_phone,
                'expires_at' => $booking->expires_at,
            ],
        ]);
    }
}