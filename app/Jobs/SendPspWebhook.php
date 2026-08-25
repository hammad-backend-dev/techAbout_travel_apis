<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;

class SendPspWebhook implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(
        private int $paymentId,
        private string $pspReference
    ) {
    }

    public function handle(): void
    {
        $status = 'succeeded';
        $timestamp = now()->timestamp;

        $payload = implode('|', [
            $this->paymentId,
            $this->pspReference,
            $status,
            $timestamp,
        ]);

        $signature = hash_hmac(
            'sha256',
            $payload,
            config('services.psp.webhook_secret')
        );

        Http::withHeaders([
            'X-PSP-Signature' => $signature,
        ])->post(
            rtrim(config('services.psp.url'), '/') . '/api/webhooks/psp',
            [
                'payment_id' => $this->paymentId,
                'psp_reference' => $this->pspReference,
                'status' => $status,
                'timestamp' => $timestamp,
            ]
        );
    }
}