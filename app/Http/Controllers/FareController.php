<?php

namespace App\Http\Controllers;

use App\Models\Fare;
use Illuminate\Http\JsonResponse;

class FareController extends Controller
{
    public function index(): JsonResponse
    {
        $fares = Fare::query()
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $fares->map(function (Fare $fare) {
                return [
                    'id' => $fare->id,
                    'origin' => $fare->origin,
                    'destination' => $fare->destination,
                    'flight_number' => $fare->flight_number,
                    'base_price' => $fare->base_price,
                    'taxes' => $fare->taxes,
                    'total' => $fare->base_price + $fare->taxes,
                    'seats_left' => $fare->seats_left,
                    'refundable' => $fare->refundable,
                    'fare_rules' => $fare->fare_rules,
                ];
            }),
        ]);
    }
}