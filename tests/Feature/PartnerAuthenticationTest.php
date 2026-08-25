<?php

namespace Tests\Feature;

use App\Models\PartnerApiKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PartnerAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private string $plainKey = 'tpk_test_K4vJFfCOtGp9bIWo6p9DBwBMvhNW0r0L';

    protected function setUp(): void
    {
        parent::setUp();

        PartnerApiKey::create([
            'name' => 'Test Partner',
            'key_hash' => Hash::make($this->plainKey),
            'scopes' => [
                'fare:read',
            ],
        ]);

        $this->seed();
    }

    public function test_request_without_api_key_returns_401(): void
    {
        $response = $this->getJson('/api/fares');

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Authentication required.',
            ]);
    }

    public function test_invalid_api_key_returns_401(): void
    {
        $response = $this->withHeader(
            'Authorization',
            'Bearer wrong-key'
        )->getJson('/api/fares');

        $response
            ->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid API key.',
            ]);
    }

    public function test_valid_api_key_is_accepted(): void
    {
        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $response
            ->assertStatus(200);
    }

    public function test_plain_api_key_is_not_stored(): void
    {
        $partner = PartnerApiKey::first();

        $this->assertNotSame(
            $this->plainKey,
            $partner->key_hash
        );

        $this->assertTrue(
            Hash::check($this->plainKey, $partner->key_hash)
        );
    }

    public function test_missing_scope_returns_403(): void
    {
        $partner = PartnerApiKey::first();

        $partner->update([
            'scopes' => [],
        ]);

        $response = $this->withToken(
            $this->plainKey
        )->getJson('/api/fares');

        $response
            ->assertStatus(403)
            ->assertJson([
                'message' => 'Insufficient scope.',
            ]);
    }
}