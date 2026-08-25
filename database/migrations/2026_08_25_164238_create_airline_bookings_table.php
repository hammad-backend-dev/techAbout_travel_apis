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
      Schema::create('airline_bookings', function (Blueprint $table) {
    $table->id();

    $table->string('idempotency_key')->unique();
    $table->string('booking_reference');
    $table->string('passenger_name');
    $table->string('pnr');

    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('airline_bookings');
    }
};
