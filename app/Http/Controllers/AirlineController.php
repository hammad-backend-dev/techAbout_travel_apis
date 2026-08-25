<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AirlineController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_reference' => [
                'required',
                'string',
            ],
            'passenger_name' => [
                'required',
                'string',
            ],
        ]);

        $pnr = Str::upper(Str::random(6));

        return response()->json([
            'status' => 'confirmed',
            'booking_reference' => $validated['booking_reference'],
            'pnr' => $pnr,
        ], 201);
    }
}