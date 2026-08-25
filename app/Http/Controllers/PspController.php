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
     * Webhook replay protection.
     */
    if (in_array(
        $payment->status,
        ['SUCCEEDED', 'FAILED', 'REFUND_REQUIRED'],
        true
    )) {
        return response()->json([
            'message' => 'Webhook already processed.',
        ]);
    }

    $payment->update([
        'status' => strtoupper($validated['status']),
        'provider_reference' => $validated['psp_reference'],
    ]);

    /*
     * Failed payment needs no ticketing.
     */
    if ($validated['status'] !== 'succeeded') {
        return response()->json([
            'message' => 'Webhook processed.',
        ]);
    }

    $booking = Booking::find($payment->booking_id);

    if (!$booking) {
        return response()->json([
            'message' => 'Booking not found.',
        ], 404);
    }

    /*
     * CASE 1:
     *
     * Customer cancelled while payment was pending.
     *
     * Payment succeeded afterwards, therefore we need a refund
     * instead of issuing a ticket.
     */
    if ($booking->status === 'CANCELLED') {
        $refundAmount = $booking->fare->refundable
            ? $booking->total
            : 0;

        $payment->update([
            'status' => 'REFUND_REQUIRED',
            'refund_amount' => $refundAmount,
        ]);

        return response()->json([
            'message' =>
                'Payment succeeded after cancellation; refund required.',
        ]);
    }

    /*
     * CASE 2:
     *
     * Payment arrived after the hold expired.
     *
     * This check is intentionally based on expires_at, not only
     * booking.status.
     */
    if (
        $booking->status === 'HELD' &&
        $booking->expires_at->isPast()
    ) {
        $refundAmount = $booking->fare->refundable
            ? $booking->total
            : 0;

        $payment->update([
            'status' => 'REFUND_REQUIRED',
            'refund_amount' => $refundAmount,
        ]);

        /*
         * The hold is no longer valid.
         *
         * We do not issue a ticket.
         */
        $booking->update([
            'status' => 'EXPIRED',
        ]);

        return response()->json([
            'message' =>
                'Payment succeeded after hold expiry; refund required.',
        ]);
    }

    /*
     * Any state other than HELD is not eligible for ticketing.
     */
    if ($booking->status !== 'HELD') {
        return response()->json([
            'message' => 'Booking is not eligible for ticketing.',
        ], 409);
    }

    /*
     * Payment succeeded while the hold was still valid.
     */
    $booking->update([
        'status' => 'CONFIRMED',
    ]);

    $airlineUrl = rtrim(
        config('services.airline.url'),
        '/'
    ) . '/api/airline/bookings';

    /*
     * Important:
     *
     * 3-second timeout.
     *
     * If the airline times out, retry once.
     *
     * Same Idempotency-Key is used for every retry, so the airline
     * cannot accidentally create two PNRs.
     */
    try {
        $airlineResponse = Http::timeout(
            config('services.airline.timeout', 3)
        )
            ->retry(
                config('services.airline.retry_times', 1),
                100
            )
            ->withHeaders([
                'Idempotency-Key' => 'booking-' . $booking->id,
            ])
            ->post($airlineUrl, [
                'booking_reference' => $booking->reference,
                'passenger_name' => $booking->customer_name,
            ]);
    } catch (\Illuminate\Http\Client\ConnectionException $e) {
        /*
         * Airline timeout / connection failure.
         *
         * Keep the booking CONFIRMED so another reconciliation/
         * retry process can attempt ticketing later.
         */
        return response()->json([
            'message' =>
                'Payment succeeded but airline is unavailable.',
        ], 202);
    }

    if ($airlineResponse->successful()) {
        $booking->update([
            'pnr' => $airlineResponse->json('pnr'),
            'status' => 'ISSUED',
        ]);
    }

    return response()->json([
        'message' => 'Webhook processed.',
    ]);
}

}