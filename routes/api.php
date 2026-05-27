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
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Api\SavedVenueController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/auth/google', [AuthController::class, 'googleLogin']);
Route::get('public/venues', [VenueController::class, 'publicIndex']);
Route::get('public/venues/{id}', [VenueController::class, 'publicShow']);

Route::prefix('venues')->group(function () {
    Route::get('/search', [VenueController::class, 'publicSearch']);
    Route::get('/popular-locations', [VenueController::class, 'popularLocations']);
    Route::get('/hero-slides', [VenueController::class, 'heroSlides']);
    Route::get('/stats-summary', [VenueController::class, 'statsSummary']);
    Route::get('/', [VenueController::class, 'publicIndex']);
    Route::get('/{id}', [VenueController::class, 'publicShow']);
});

/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (Require Auth Token)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Auth & Profile
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/user/profile', [AuthController::class, 'profile']);
    Route::post('/user/profile', [AuthController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);


    // Customer Booking Routes
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    Route::get('/my-bookings', [BookingController::class, 'userBookings']);
    Route::get('/bookings/{id}/invoice', [BookingController::class, 'invoice']);

    // Customer Inquiry Routes
    Route::post('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'store']);
    Route::get('/user/inquiries', [VenueInquiryController::class, 'getUserInquiries']);
    Route::get('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'getVenueInquiries']);
    Route::put('/inquiries/{id}/status', [VenueInquiryController::class, 'updateStatus']);
    Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);

    // Saved Venues Routes
    Route::get('/user/saved-venues', [SavedVenueController::class, 'index']);
    Route::post('/user/saved-venues/{venueId}', [SavedVenueController::class, 'save']);
    Route::delete('/user/saved-venues/{venueId}', [SavedVenueController::class, 'unsave']);
    Route::get('/user/payments', [BookingController::class, 'paymentHistory']);

    // Owner Routes
    Route::prefix('owner')->group(function () {
        Route::get('/dashboard', [VenueController::class, 'dashboardStats']);
        Route::apiResource('venues', VenueController::class);
        Route::get('/bookings', [BookingController::class, 'ownerBookings']);
        Route::post('/bookings/{id}/status', [BookingController::class, 'updateStatus']);
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']);
        Route::get('/payments', [BookingController::class, 'ownerPayments']);
    });

    // Admin Routes
    Route::prefix('admin')->group(function () {
        Route::get('/dashboard-stats', [AdminDashboardController::class, 'index']);
        Route::get('/venues', [VenueController::class, 'adminVenues']);
        Route::get('/venues/approvals', [VenueController::class, 'adminApprovals']);
        Route::post('/venues/{id}/approve', [VenueController::class, 'approve']);
        Route::post('/venues/{id}/reject', [VenueController::class, 'reject']);
        Route::apiResource('users', UserController::class);
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']);
        Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);
    });

    // Payment initiation (requires auth)
    Route::post('/payment/initiate', [PaymentController::class, 'initiateEsewa']);

    // Khalti Payment Routes
    Route::post('/khalti-payment/initiate', [KhaltiPaymentController::class, 'initiate']);
    Route::post('/khalti-payment/initiate-advance', [KhaltiPaymentController::class, 'initiate']);
    Route::post('/khalti-payment/initiate-full', [KhaltiPaymentController::class, 'initiateFullPayment']);

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
    });
});

// eSewa callbacks (public)
Route::any('/payment/esewa/success', [PaymentController::class, 'esewaSuccess'])->name('esewa.success');
Route::any('/payment/esewa/failure', [PaymentController::class, 'esewaFailure'])->name('esewa.failure');

// Khalti verification endpoints (public)
Route::any('/khalti-payment/verify', [KhaltiPaymentController::class, 'verify']);
Route::any('/khalti-payment/verify-full', [KhaltiPaymentController::class, 'verifyFullPayment']);