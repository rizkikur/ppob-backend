<?php

use App\Domain\Favorite\Http\Controllers\FavoriteController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::post('/favorites', [FavoriteController::class, 'store']);
    Route::patch('/favorites/{id}', [FavoriteController::class, 'update'])->whereNumber('id');
    Route::delete('/favorites/{id}', [FavoriteController::class, 'destroy'])->whereNumber('id');
});
