<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PspController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $pspReference = 'PSP-' . Str::upper(Str::random(6));

        return response()->json([
            'status' => 'accepted',
            'psp_reference' => $pspReference,
            'payment_id' => $validated['payment_id'],
        ], 202);
    }
}