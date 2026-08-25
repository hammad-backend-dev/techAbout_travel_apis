<?php

use App\Http\Controllers\FareController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HoldController;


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