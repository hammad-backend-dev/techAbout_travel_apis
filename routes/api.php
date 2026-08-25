<?php

use App\Http\Controllers\AirlineController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CancellationController;
use App\Http\Controllers\FareController;
use App\Http\Controllers\HoldController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PspController;
use Illuminate\Support\Facades\Route;


//fares fetch route for partners with auth and scope middleware
Route::middleware([
    'partner.auth',
    'scope:fare:read',
])->get('/fares', [FareController::class, 'index']);


//holds route for partners with auth and scope middleware
Route::middleware([
    'partner.auth',
    'scope:booking:create',
])->post('/holds', [HoldController::class, 'store']);

Route::get('/bookings/{reference}', [BookingController::class, 'show']);


Route::post(
    '/bookings/{reference}/payment',
    [PaymentController::class, 'store']
);

Route::post(
    '/psp/payments',
    [PspController::class, 'store']
);

Route::post(
    '/webhooks/psp',
    [PspController::class, 'handle']
);

Route::post(
    '/airline/bookings',
    [AirlineController::class, 'store']
);


Route::post(
    '/bookings/{reference}/cancel',
    [CancellationController::class, 'store']
);

