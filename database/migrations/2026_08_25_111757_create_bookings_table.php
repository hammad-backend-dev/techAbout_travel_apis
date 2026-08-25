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
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('fare_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('reference', 10)->unique();

            $table->string('status');

            // Price snapshot at hold creation.
            $table->unsignedBigInteger('base_price');
            $table->unsignedBigInteger('taxes');
            $table->unsignedBigInteger('total');

            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone');

            $table->timestamp('expires_at')->nullable();

            $table->string('pnr')->nullable();

            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
