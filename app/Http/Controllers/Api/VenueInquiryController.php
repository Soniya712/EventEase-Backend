<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Models\VenueInquiry;
use App\Mail\VenueInquiryConfirmation;
use App\Mail\VenueInquiryNotification;
use App\Mail\VenueInquiryReplyNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class VenueInquiryController extends Controller
{
    /**
     * Store a new venue inquiry
     */
    public function store(Request $request, $venueId)
    {
        try {
            // Find the venue
            $venue = Venue::findOrFail($venueId);

            // Validate the request
            $validator = Validator::make($request->all(), [
                'full_name' => 'required|string|max:255',
                'contact' => 'required|string|max:20',
                'email' => 'required|email|max:255',
                'message' => 'required|string|min:10|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Create the inquiry
            $inquiry = VenueInquiry::create([
                'venue_id' => $venue->id,
                'user_id' => auth()->id() ?? null,
                'full_name' => $request->full_name,
                'contact' => $request->contact,
                'email' => $request->email,
                'message' => $request->message,
                'status' => 'pending'
            ]);

            // Send email confirmation to user
            try {
                Mail::to($inquiry->email)->send(new VenueInquiryConfirmation($inquiry, $venue));
                
                // Send notification to venue owner
                if ($venue->owner && $venue->owner->email) {
                    Mail::to($venue->owner->email)->send(new VenueInquiryNotification($inquiry, $venue));
                }
            } catch (\Exception $e) {
                Log::error('Failed to send inquiry email: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Inquiry submitted successfully',
                'data' => $inquiry
            ], 201);
            
        } catch (\Exception $e) {
            Log::error('Error storing inquiry: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit inquiry: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get inquiries for a specific venue (Venue Owner)
     */
    public function getVenueInquiries(Request $request, $venueId)
    {
        try {
            $user = auth()->user();
            
            // Check if user is authenticated
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated - Please login to view inquiries'
                ], 401);
            }
            
            // Find the venue
            $venue = Venue::findOrFail($venueId);
            
            // Debug: Log the user and venue info
            Log::info('Checking venue inquiry access', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'user_roles' => $user->getRoleNames(),
                'venue_id' => $venue->id,
                'venue_owner_id' => $venue->owner_id,
                'is_admin' => $user->hasRole('admin'),
                'is_owner' => $user->hasRole('owner'),
                'owns_venue' => $user->id === $venue->owner_id
            ]);
            
            // Check if user is venue owner or admin
            $isAuthorized = false;
            
            // Check if user has admin role using Spatie
            if ($user->hasRole('admin')) {
                $isAuthorized = true;
            }
            // Check if user is the venue owner
            elseif ($user->id === $venue->owner_id) {
                $isAuthorized = true;
            }
            // Check if user has owner role and owns this venue
            elseif ($user->hasRole('owner') && $user->id === $venue->owner_id) {
                $isAuthorized = true;
            }
            
            if (!$isAuthorized) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized - You do not have permission to view these inquiries',
                    'debug' => [
                        'user_id' => $user->id,
                        'venue_owner_id' => $venue->owner_id,
                        'user_roles' => $user->getRoleNames()->toArray(),
                        'is_admin' => $user->hasRole('admin'),
                        'is_owner' => $user->hasRole('owner')
                    ]
                ], 403);
            }

            $inquiries = VenueInquiry::where('venue_id', $venueId)
                ->with('user')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $inquiries
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching venue inquiries: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch inquiries: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all inquiries for venues owned by the authenticated owner
     */
    public function getOwnerAllInquiries(Request $request)
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }
            
            Log::info('Fetching owner inquiries', [
                'user_id' => $user->id,
                'user_roles' => $user->getRoleNames()
            ]);
            
            // Check if user is owner or admin
            if (!$user->hasRole('owner') && !$user->hasRole('admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized - Only venue owners and admins can view inquiries'
                ], 403);
            }

            // If admin, they can see all inquiries
            if ($user->hasRole('admin')) {
                $inquiries = VenueInquiry::with(['venue', 'user'])
                    ->orderBy('created_at', 'desc')
                    ->paginate($request->get('per_page', 15));
            } else {
                // Owner sees only inquiries for their venues
                $venues = Venue::where('owner_id', $user->id)->pluck('id');
                
                if ($venues->isEmpty()) {
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'current_page' => 1,
                            'per_page' => 15,
                            'total' => 0
                        ]
                    ]);
                }
                
                $inquiries = VenueInquiry::whereIn('venue_id', $venues)
                    ->with(['venue', 'user'])
                    ->orderBy('created_at', 'desc')
                    ->paginate($request->get('per_page', 15));
            }

            return response()->json([
                'success' => true,
                'data' => $inquiries
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching owner inquiries: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch inquiries: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get user's inquiries
     */
    public function getUserInquiries(Request $request)
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }
            
            $inquiries = VenueInquiry::where('user_id', $user->id)
                ->with('venue')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $inquiries
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching user inquiries: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch inquiries'
            ], 500);
        }
    }

    /**
     * Update inquiry status (Venue Owner/Admin)
     */
    public function updateStatus(Request $request, $id)
    {
        try {
            $inquiry = VenueInquiry::findOrFail($id);
            $venue = $inquiry->venue;
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }
            
            // Check if user is venue owner or admin
            $isAuthorized = false;
            
            if ($user->hasRole('admin')) {
                $isAuthorized = true;
            } elseif ($user->id === $venue->owner_id) {
                $isAuthorized = true;
            } elseif ($user->hasRole('owner') && $user->id === $venue->owner_id) {
                $isAuthorized = true;
            }
            
            if (!$isAuthorized) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized - You do not have permission to update this inquiry'
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'status' => 'required|in:pending,replied,completed',
                'admin_reply' => 'required_if:status,replied|nullable|string|max:1000'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = ['status' => $request->status];
            
            if ($request->status === 'replied' && $request->admin_reply) {
                $updateData['admin_reply'] = $request->admin_reply;
                $updateData['replied_at'] = now();
                
                // Send email notification about reply
                try {
                    Mail::to($inquiry->email)->send(new VenueInquiryReplyNotification($inquiry, $venue));
                } catch (\Exception $e) {
                    Log::error('Failed to send reply email: ' . $e->getMessage());
                }
            }
            
            $inquiry->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Inquiry updated successfully',
                'data' => $inquiry
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error updating inquiry status: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update inquiry: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get inquiry statistics for dashboard
     */
    public function getStats(Request $request)
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }
            
            if ($user->hasRole('admin')) {
                // Admin sees all inquiries stats
                $total = VenueInquiry::count();
                $pending = VenueInquiry::where('status', 'pending')->count();
                $replied = VenueInquiry::where('status', 'replied')->count();
                $completed = VenueInquiry::where('status', 'completed')->count();
            } elseif ($user->hasRole('owner')) {
                // Owner only sees inquiries for their venues
                $venues = Venue::where('owner_id', $user->id)->pluck('id');
                $total = VenueInquiry::whereIn('venue_id', $venues)->count();
                $pending = VenueInquiry::whereIn('venue_id', $venues)->where('status', 'pending')->count();
                $replied = VenueInquiry::whereIn('venue_id', $venues)->where('status', 'replied')->count();
                $completed = VenueInquiry::whereIn('venue_id', $venues)->where('status', 'completed')->count();
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'pending' => $pending,
                    'replied' => $replied,
                    'completed' => $completed
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching inquiry stats: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics'
            ], 500);
        }
    }
}