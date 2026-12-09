<?php

use App\Domain\Inquiry\Http\Controllers\InquiryController;
use Illuminate\Support\Facades\Route;

Route::post('/inquiry', [InquiryController::class, 'store'])->middleware('auth:sanctum');
