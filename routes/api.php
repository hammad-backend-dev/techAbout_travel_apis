<?php

use App\Http\Controllers\FareController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


//fares fetch route for partners with auth and scope middleware
Route::middleware([
    'partner.auth',
    'scope:fare:read',
])->get('/fares', [FareController::class, 'index']);