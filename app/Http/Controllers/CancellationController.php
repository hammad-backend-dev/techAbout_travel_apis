<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CancellationController extends Controller
{
    public function store(
        Request $request,
        string $reference
    ): JsonResponse {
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

        if ($customerToken->booking_id !== $booking->id) {
            return response()->json([
                'message' => 'Booking not found.',
            ], 404);
        }

        $result = DB::transaction(function () use ($booking) {
            $booking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if (!in_array(
                $booking->status,
                ['HELD', 'CONFIRMED', 'ISSUED'],
                true
            )) {
                abort(
                    409,
                    'Booking cannot be cancelled in its current state.'
                );
            }

            $fare = $booking->fare()
                ->lockForUpdate()
                ->first();

            $payment = $booking->payment()
                ->lockForUpdate()
                ->first();

            /*
             * The assessment only gives us refundable/non-refundable.
             *
             * Therefore:
             *
             * refundable     = full booking total
             * non-refundable = zero
             */
            $refundAmount = 0;

            /*
             * Payment is still pending.
             *
             * No money has been confirmed as captured yet.
             * If the PSP later says succeeded, the webhook
             * will create the refund requirement.
             */
            if ($payment && $payment->status === 'PENDING') {
                $refundAmount = 0;
            }

            if ($payment && $payment->status === 'SUCCEEDED') {
                $refundAmount = $fare->refundable
                    ? $booking->total
                    : 0;
            }

            if ($payment && $payment->status === 'SUCCEEDED') {
                $payment->update([
                    'status' => 'REFUND_REQUIRED',
                    'refund_amount' => $refundAmount,
                ]);
            }

            /*
             * Only HELD bookings own a currently reserved seat.
             *
             * CONFIRMED/ISSUED bookings have already progressed
             * beyond the hold, so we must not return another seat.
             */
            if ($booking->status === 'HELD') {
                $fare->increment('seats_left');
            }

            $booking->update([
                'status' => 'CANCELLED',
            ]);

            return [
                'booking' => $booking->fresh(),
                'refund_amount' => $refundAmount,
            ];
        });

        return response()->json([
            'data' => [
                'reference' => $result['booking']->reference,
                'status' => $result['booking']->status,
                'refund_amount' => $result['refund_amount'],
            ],
        ]);
    }
}