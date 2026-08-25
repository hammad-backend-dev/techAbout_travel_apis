<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');



Route::middleware([
    'partner.auth',
    'scope:fare:read',
])->get('/test-auth', function (Illuminate\Http\Request $request) {
    return response()->json([
        'message' => 'Authenticated successfully.',
    ]);
});