<?php

use App\Domain\Promo\Http\Controllers\PromoController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/promos', [PromoController::class, 'index']);
    Route::post('/promos/validate', [PromoController::class, 'validatePromo']);
});
