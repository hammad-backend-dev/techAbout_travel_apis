<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $fillable = [
        'fare_id',
        'reference',
        'status',
        'base_price',
        'taxes',
        'total',
        'customer_name',
        'customer_email',
        'customer_phone',
        'expires_at',
        'pnr',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function fare(): BelongsTo
    {
        return $this->belongsTo(Fare::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function customerToken(): HasOne
    {
        return $this->hasOne(CustomerToken::class);
    }
}