<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fare extends Model
{
    protected $fillable = [
        'origin',
        'destination',
        'flight_number',
        'base_price',
        'taxes',
        'seats_left',
        'refundable',
        'fare_rules',
    ];

    protected $casts = [
        'refundable' => 'boolean',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}