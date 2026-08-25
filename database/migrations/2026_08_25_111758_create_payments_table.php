<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('booking_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('idempotency_key');

            $table->string('request_hash');

            $table->unsignedBigInteger('amount');

            $table->string('status');

            $table->string('provider_reference')->nullable();
            $table->unsignedBigInteger('refund_amount')
                ->nullable();

            $table->timestamps();

            $table->unique(['booking_id', 'idempotency_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
