<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\VenueInquiryController;
use App\Http\Controllers\Api\VenueController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AdminDashboardController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

// Authentication
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Customer Browsing (Public)
Route::get('public/venues', [VenueController::class, 'publicIndex']);
Route::get('public/venues/{id}', [VenueController::class, 'publicShow']);

/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (Require Auth Token)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    
    // User Management
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    /*
    | CUSTOMER BOOKING ROUTES
    */
    Route::post('/bookings', [BookingController::class, 'store']);       
    Route::get('/my-bookings', [BookingController::class, 'userBookings']); 

    /*
    | CUSTOMER INQUIRY ROUTES
    */
    // Submit a new inquiry
    Route::post('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'store']);
    
    // Get user's own inquiries
    Route::get('/user/inquiries', [VenueInquiryController::class, 'getUserInquiries']);
    
    // Get inquiries for a specific venue (owner only)
    Route::get('/venues/{venueId}/inquiries', [VenueInquiryController::class, 'getVenueInquiries']);
    
    // Update inquiry status (reply, mark as completed)
    Route::put('/inquiries/{id}/status', [VenueInquiryController::class, 'updateStatus']);
    
    // Get inquiry statistics for dashboard
    Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);

    /*
    | OWNER ROUTES
    */
    Route::prefix('owner')->group(function () {
        Route::get('/dashboard', [VenueController::class, 'dashboardStats']);
        Route::apiResource('venues', VenueController::class);
        
        // Owner Booking Management
        Route::get('/bookings', [BookingController::class, 'ownerBookings']); 
        Route::post('/bookings/{id}/status', [BookingController::class, 'updateStatus']);
        
        // Owner Inquiry Management - Get all inquiries for owner's venues
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']);
    });

    /*
    | ADMIN ROUTES
    */
    Route::prefix('admin')->group(function () {
        // Admin Dashboard Stats
        Route::get('/dashboard-stats', [AdminDashboardController::class, 'index']);

        // Venue Approvals
        Route::get('/venues/approvals', [VenueController::class, 'adminApprovals']);
        Route::post('/venues/{id}/approve', [VenueController::class, 'approve']);
        Route::post('/venues/{id}/reject', [VenueController::class, 'reject']);
        
        // User Management (Admin only)
        Route::apiResource('users', UserController::class);
        
        // Admin Inquiry Management - View all inquiries
        Route::get('/inquiries', [VenueInquiryController::class, 'getOwnerAllInquiries']); // Admin can see all
        Route::get('/inquiries/stats', [VenueInquiryController::class, 'getStats']);
    });
});