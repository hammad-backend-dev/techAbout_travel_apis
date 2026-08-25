<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'booking_id',
        'idempotency_key',
        'request_hash',
        'amount',
        'status',
        'provider_reference',
            'refund_amount',
            

    ];

    protected $casts = [
    'refund_amount' => 'integer',
    'amount' => 'integer',
];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}