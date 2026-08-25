<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AirlineBooking extends Model
{
    protected $fillable = [
        'idempotency_key',
        'booking_reference',
        'passenger_name',
        'pnr',
    ];
}