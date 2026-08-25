<?php

namespace Database\Seeders;

use App\Models\PartnerApiKey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PartnerApiKeySeeder extends Seeder
{
    public function run(): void
    {
        $plainKey = 'tpk_test_' . Str::random(32);

        PartnerApiKey::create([
            'name' => 'Assessment Partner',
            'key_hash' => Hash::make($plainKey),
            'scopes' => [
                'fare:read',
                'booking:create',
                'booking:read',
                'payment:create',
                'booking:cancel',
            ],
        ]);
//tpk_test_K4vJFfCOtGp9bIWo6p9DBwBMvhNW0r0L
        $this->command->info("Test partner API key: {$plainKey}");
    }
}