<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\VenueInquiryController;
use App\Http\Controllers\Api\VenueController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\KhaltiPaymentController;
use App\Http\Controllers\PaymentController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('public/venues', [VenueController::class, 'publicIndex']);
Route::get('public/venues/{id}', [VenueController::class, 'publicShow']);

// Public routes (no authentication needed)
Route::prefix('venues')->group(function () {
    Route::get('/search', [VenueController::class, 'publicSearch']);          // Search with filters
    Route::get('/popular-locations', [VenueController::class, 'popularLocations']); // Homepage locations
    Route::get('/hero-slides', [VenueController::class, 'heroSlides']);       // Homepage hero slides
    Route::get('/stats-summary', [VenueController::class, 'statsSummary']);   // Stats for homepage
    Route::get('/', [VenueController::class, 'publicIndex']);                 // All venues (existing)
    Route::get('/{id}', [VenueController::class, 'publicShow']);              // Single venue (existing)
});

/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (Require Auth Token)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Customer Booking Routes
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    Route::get('/my-bookings', [BookingController::class, 'userBookings']);

    // Customer Inquiry Routes
    Route::post('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'store']);
    Route::get('/user/inquiries', [VenueInquiryController::class, 'getUserInquiries']);
    Route::get('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'getVenueInquiries']);
    Route::put('/inquiries/{id}/status', [VenueInquiryController::class, 'updateStatus']);
    Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);

    // Owner Routes
    Route::prefix('owner')->group(function () {
        Route::get('/dashboard', [VenueController::class, 'dashboardStats']);
        Route::apiResource('venues', VenueController::class);
        Route::get('/bookings', [BookingController::class, 'ownerBookings']);
        Route::post('/bookings/{id}/status', [BookingController::class, 'updateStatus']);
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']);
    });

    // Admin Routes
    Route::prefix('admin')->group(function () {
        Route::get('/dashboard-stats', [AdminDashboardController::class, 'index']);
        Route::get('/venues/approvals', [VenueController::class, 'adminApprovals']);
        Route::post('/venues/{id}/approve', [VenueController::class, 'approve']);
        Route::post('/venues/{id}/reject', [VenueController::class, 'reject']);
        Route::apiResource('users', UserController::class);
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']);
        Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);
    });

    // Payment initiation (requires auth)
    Route::post('/payment/initiate', [PaymentController::class, 'initiateEsewa']);
});

// eSewa callbacks – MUST be public (no auth)
Route::any('/payment/esewa/success', [PaymentController::class, 'esewaSuccess'])->name('esewa.success');
Route::any('/payment/esewa/failure', [PaymentController::class, 'esewaFailure'])->name('esewa.failure');

Route::post('/khalti-payment/initiate', [KhaltiPaymentController::class, 'initiate'])->middleware('auth:sanctum');
Route::any('/khalti-payment/verify', [KhaltiPaymentController::class, 'verify']);
Route::post('/khalti-payment/initiate-full', [KhaltiPaymentController::class, 'initiateFullPayment'])->middleware('auth:sanctum');
Route::get('/khalti-payment/verify-full', [KhaltiPaymentController::class, 'verifyFullPayment']);