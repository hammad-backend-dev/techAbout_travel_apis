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
        Schema::create('fares', function (Blueprint $table) {
            $table->id();
            
            $table->string('origin', 3);
            $table->string('destination', 3);
            $table->string('flight_number');

            // All money values are stored in paisa.
            $table->unsignedBigInteger('base_price');
            $table->unsignedBigInteger('taxes');

            $table->unsignedInteger('seats_left');

            $table->boolean('refundable');

            $table->text('fare_rules');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fares');
    }
};
