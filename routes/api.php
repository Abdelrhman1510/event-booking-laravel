<?php

use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Bookings\BookingController;
use App\Http\Controllers\Api\Events\EventController;
use App\Http\Controllers\Api\Payments\PaymentController;
use App\Http\Controllers\Api\Tickets\TicketController;
use App\Http\Controllers\Api\Users\UserController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', RegisterController::class);
Route::post('/login', LoginController::class);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    // Auth routes
    Route::post('/logout', LogoutController::class);
    Route::get('/me', [UserController::class, 'me']);

    // Events routes
    Route::apiResource('events', EventController::class);
    Route::get('/events', [EventController::class, 'index']);

    // Tickets routes
    Route::apiResource('tickets', TicketController::class)->only(['update', 'destroy']);
    Route::post('/events/{event}/tickets', [TicketController::class, 'store']);

    // Bookings routes
    Route::post('/tickets/{ticket}/bookings', [BookingController::class, 'store']);
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::put('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);

    // Payments routes
    Route::post('/bookings/{booking}/payment', [PaymentController::class, 'store']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);
});
