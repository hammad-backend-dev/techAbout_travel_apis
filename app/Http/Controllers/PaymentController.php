<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerToken;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PaymentController extends Controller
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

        // Validate the request body.
        $validated = $request->validate([
            'payment_method' => [
                'required',
                'string',
                'in:card,bank',
            ],
        ]);

        // Store a hash of the request body so we can detect
        // the same idempotency key being used differently.
        $requestHash = hash(
            'sha256',
            json_encode($validated)
        );

        $existingPayment = Payment::query()
            ->where('booking_id', $booking->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existingPayment) {
            if ($existingPayment->request_hash !== $requestHash) {
                return response()->json([
                    'message' => 'Idempotency-Key was already used with a different request.',
                ], 409);
            }

            return response()->json([
                'data' => [
                    'payment_id' => $existingPayment->id,
                    'status' => $existingPayment->status,
                    'amount' => $existingPayment->amount,
                    'psp_reference' => $existingPayment->provider_reference,
                ],
            ]);
        }

        if ($booking->status !== 'HELD') {
            return response()->json([
                'message' => 'Booking cannot be paid in its current state.',
            ], 409);
        }

        if ($booking->expires_at->isPast()) {
            return response()->json([
                'message' => 'Booking hold has expired.',
            ], 409);
        }
$payment = DB::transaction(function () use (
    $booking,
    $idempotencyKey,
    $requestHash
) {
    return Payment::create([
        'booking_id' => $booking->id,
        'idempotency_key' => $idempotencyKey,
        'request_hash' => $requestHash,
        'amount' => $booking->total,
        'status' => 'PENDING',
    ]);
});

$pspUrl = rtrim(config('services.psp.url'), '/') . '/api/psp/payments';

$pspResponse = Http::post(
    $pspUrl,
    [
        'payment_id' => $payment->id,
        'amount' => $payment->amount,
    ]
);

if ($pspResponse->successful()) {
    $payment->update([
        'provider_reference' => $pspResponse->json('psp_reference'),
    ]);
}

return response()->json([
    'data' => [
        'payment_id' => $payment->id,
        'status' => $payment->status,
        'amount' => $payment->amount,
        'psp_reference' => $payment->provider_reference,
    ],
], 202);
    }
}