<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Venue;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index()
    {
        try {
            // 1. Calculate General Stats
            $totalUsers = User::count();
            $totalVenues = Venue::count();
            $pendingApprovals = Venue::where('status', 'pending')->count();
            
            // 2. Booking Stats
            // Active bookings usually means 'confirmed' and in the future
            $activeBookings = Booking::where('status', 'confirmed')
                                    ->where('event_date', '>=', now())
                                    ->count();

            // 3. Revenue Stats
            // Calculating total amount from all confirmed bookings
            $totalRevenue = Booking::where('status', 'confirmed')->sum('total_amount');

            // 4. Verification Rate (Used for the Venue card subtitle)
            $verifiedVenuesCount = Venue::where('status', 'approved')->count();
            $verificationRate = $totalVenues > 0 ? round(($verifiedVenuesCount / $totalVenues) * 100) : 0;

            // 5. Recent Activity (Merging latest Venues and Bookings)
            $recentVenues = Venue::latest()->take(3)->get()->map(function($item) {
                return [
                    'action' => 'New venue registered: ' . $item->name,
                    'user' => $item->user->name ?? 'Unknown',
                    'time' => $item->created_at->diffForHumans(),
                    'type' => 'info'
                ];
            });

            $recentBookings = Booking::latest()->take(3)->get()->map(function($item) {
                return [
                    'action' => 'New booking for ' . $item->venue->name,
                    'user' => $item->user->name ?? 'Customer',
                    'time' => $item->created_at->diffForHumans(),
                    'type' => 'success'
                ];
            });

            return response()->json([
                'stats' => [
                    'totalUsers' => $totalUsers,
                    'totalVenues' => $totalVenues,
                    'activeBookings' => $activeBookings,
                    'totalRevenue' => $totalRevenue,
                    'systemHealth' => 100, // Usually static unless monitoring server
                    'pendingApprovals' => $pendingApprovals,
                    'verificationRate' => $verificationRate
                ],
                'recentActivity' => $recentVenues->concat($recentBookings)->sortByDesc('time')->values()->take(5)
            ]);

        } catch (\Exception $e) {
            return response()->json(['message' => 'Error fetching dashboard data', 'error' => $e->getMessage()], 500);
        }
    }
}