<?php

namespace App\Http\Controllers;

use App\Jobs\SendPspWebhook;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Booking;
use Illuminate\Support\Facades\Http;

class PspController extends Controller
{
public function store(Request $request): JsonResponse
{
    $validated = $request->validate([
        'payment_id' => ['required', 'integer'],
        'amount' => ['required', 'integer', 'min:1'],
    ]);

    $pspReference = 'PSP-' . Str::upper(Str::random(6));

    SendPspWebhook::dispatch(
        $validated['payment_id'],
        $pspReference
    )->delay(now()->addSeconds(random_int(0, 2)));

    return response()->json([
        'status' => 'accepted',
        'psp_reference' => $pspReference,
        'payment_id' => $validated['payment_id'],
    ], 202);
}

    public function handle(Request $request): JsonResponse
    {
        $signature = $request->header('X-PSP-Signature');

        if (!$signature) {
            return response()->json([
                'message' => 'Webhook signature required.',
            ], 401);
        }

        $validated = $request->validate([
            'payment_id' => ['required', 'integer'],
            'psp_reference' => ['required', 'string'],
            'status' => ['required', 'string', 'in:succeeded,failed'],
            'timestamp' => ['required', 'integer'],
        ]);

        $payload = implode('|', [
            $validated['payment_id'],
            $validated['psp_reference'],
            $validated['status'],
            $validated['timestamp'],
        ]);

        $expectedSignature = hash_hmac(
            'sha256',
            $payload,
            config('services.psp.webhook_secret')
        );

        if (!hash_equals($expectedSignature, $signature)) {
            return response()->json([
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        // Reject webhooks that are too old.
        if (abs(now()->timestamp - $validated['timestamp']) > 300) {
            return response()->json([
                'message' => 'Webhook timestamp is invalid.',
            ], 401);
        }

        $payment = Payment::find($validated['payment_id']);

        if (!$payment) {
            return response()->json([
                'message' => 'Payment not found.',
            ], 404);
        }

        /*
         * The PSP may send the same webhook more than once.
         *
         * If the payment has already reached a final state,
         * there is nothing more to do.
         */
        if (in_array($payment->status, ['SUCCEEDED', 'FAILED'], true)) {
            return response()->json([
                'message' => 'Webhook already processed.',
            ]);
        }

      $payment->update([
    'status' => strtoupper($validated['status']),
    'provider_reference' => $validated['psp_reference'],
]);

if ($validated['status'] === 'succeeded') {
    $booking = Booking::find($payment->booking_id);

    if (!$booking) {
        return response()->json([
            'message' => 'Booking not found.',
        ], 404);
    }

    // Payment has succeeded, so the booking is now confirmed.
    $booking->update([
        'status' => 'CONFIRMED',
    ]);

    $airlineUrl = rtrim(
        config('services.airline.url'),
        '/'
    ) . '/api/airline/bookings';

    $airlineResponse = Http::post($airlineUrl, [
        'booking_reference' => $booking->reference,
        'passenger_name' => $booking->customer_name,
    ]);

    if ($airlineResponse->successful()) {
        $booking->update([
            'pnr' => $airlineResponse->json('pnr'),
            'status' => 'ISSUED',
        ]);
    }
}

return response()->json([
    'message' => 'Webhook processed.',
]);
    }
}