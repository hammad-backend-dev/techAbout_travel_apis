<?php

namespace Tests\Feature;

use App\Jobs\SendPspWebhook;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PspTest extends TestCase
{
    public function test_psp_accepts_payment(): void
    {
        $response = $this->postJson('/api/psp/payments', [
            'payment_id' => 1,
            'amount' => 8425050,
        ]);

        $response
            ->assertStatus(202)
            ->assertJson([
                'status' => 'accepted',
                'payment_id' => 1,
            ]);

        $this->assertNotEmpty(
            $response->json('psp_reference')
        );
    }

    public function test_psp_schedules_webhook(): void
{
    Queue::fake();

    $response = $this->postJson('/api/psp/payments', [
        'payment_id' => 1,
        'amount' => 8425050,
    ]);

    $response->assertStatus(202);

    Queue::assertPushed(
        SendPspWebhook::class,
        function ($job) {
            return true;
        }
    );
}
}