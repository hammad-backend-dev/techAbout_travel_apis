<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerApiKey extends Model
{
    protected $fillable = [
        'name',
        'key_hash',
        'scopes',
    ];

    protected $casts = [
        'scopes' => 'array',
    ];
}