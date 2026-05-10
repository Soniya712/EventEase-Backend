<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Venue;
use App\Models\VenueInquiry;
use App\Models\Notification;
use App\Mail\VenueInquiryConfirmation;
use App\Mail\VenueInquiryNotification;
use App\Mail\VenueInquiryReplyNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class VenueInquiryController extends Controller
{
    public function store(Request $request, $venueId)
    {
        try {
            $venue = Venue::findOrFail($venueId);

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

            $inquiry = VenueInquiry::create([
                'venue_id' => $venue->id,
                'user_id' => auth()->id() ?? null,
                'full_name' => $request->full_name,
                'contact' => $request->contact,
                'email' => $request->email,
                'message' => $request->message,
                'status' => 'pending'
            ]);

            // Send emails
            try {
                Mail::to($inquiry->email)->send(new VenueInquiryConfirmation($inquiry, $venue));
                if ($venue->owner && $venue->owner->email) {
                    Mail::to($venue->owner->email)->send(new VenueInquiryNotification($inquiry, $venue));
                }
            } catch (\Exception $e) {
                Log::error('Email sending failed: ' . $e->getMessage());
            }

            // 🔔 Notify venue owner
            if ($venue->owner) {
                Notification::create([
                    'user_id' => $venue->owner->id,
                    'type' => 'new_inquiry',
                    'title' => 'New Venue Enquiry',
                    'message' => "{$inquiry->full_name} sent an enquiry for {$venue->name}",
                    'data' => [
                        'inquiry_id' => $inquiry->id,
                        'venue_id' => $venue->id,
                        'role' => 'owner',
                    ],
                    'is_read' => false,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Inquiry submitted successfully',
                'data' => $inquiry
            ], 201);
        } catch (\Exception $e) {
            Log::error('Store inquiry error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit inquiry'
            ], 500);
        }
    }

    public function getOwnerAllInquiries(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->hasRole('owner')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $perPage = $request->get('per_page', 15);
        $inquiries = VenueInquiry::whereHas('venue', fn($q) => $q->where('owner_id', $user->id))
            ->with(['venue', 'user'])
            ->latest()
            ->paginate($perPage);

        return response()->json(['success' => true, 'data' => $inquiries]);
    }

    public function getUserInquiries(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $inquiries = VenueInquiry::where('user_id', $user->id)
            ->with('venue')
            ->latest()
            ->paginate($request->get('per_page', 15));

        return response()->json(['success' => true, 'data' => $inquiries]);
    }

    public function updateStatus(Request $request, $id)
    {
        try {
            $inquiry = VenueInquiry::findOrFail($id);
            $venue = $inquiry->venue;
            $user = auth()->user();

            // Authorization: only venue owner or admin
            $isOwner = $user && ($user->id === $venue->owner_id || $user->hasRole('admin'));
            if (!$isOwner) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            $validator = Validator::make($request->all(), [
                'status' => 'required|in:pending,replied,completed',
                'admin_reply' => 'required_if:status,replied|nullable|string|max:1000'
            ]);

            if ($validator->fails()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }

            $updateData = ['status' => $request->status];
            if ($request->status === 'replied' && $request->admin_reply) {
                $updateData['admin_reply'] = $request->admin_reply;
                $updateData['replied_at'] = now();

                // Send email to customer
                try {
                    Mail::to($inquiry->email)->send(new VenueInquiryReplyNotification($inquiry, $venue));
                } catch (\Exception $e) {
                    Log::error('Reply email failed: ' . $e->getMessage());
                }

                // 🔔 Notify the customer (if they have an account)
                if ($inquiry->user_id) {
                    Notification::create([
                        'user_id' => $inquiry->user_id,
                        'type' => 'inquiry_reply',
                        'title' => 'Reply to Your Enquiry',
                        'message' => "The owner of {$venue->name} replied to your enquiry.",
                        'data' => [
                            'inquiry_id' => $inquiry->id,
                            'venue_id' => $venue->id,
                            'role' => 'customer',
                        ],
                        'is_read' => false,
                    ]);
                }
            }

            $inquiry->update($updateData);
            return response()->json(['success' => true, 'message' => 'Inquiry updated']);
        } catch (\Exception $e) {
            Log::error('Update status error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Update failed'], 500);
        }
    }

    public function showForOwner($id)
    {
        $inquiry = VenueInquiry::whereHas('venue', fn($q) => $q->where('owner_id', auth()->id()))->findOrFail($id);
        return response()->json($inquiry);
    }

    public function showForCustomer($id)
    {
        $inquiry = VenueInquiry::where('user_id', auth()->id())->findOrFail($id);
        return response()->json($inquiry);
    }

    public function getStats(Request $request)
    {
        $user = auth()->user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);

        if ($user->hasRole('admin')) {
            $pending = VenueInquiry::where('status', 'pending')->count();
            $total = VenueInquiry::count();
        } elseif ($user->hasRole('owner')) {
            $venueIds = Venue::where('owner_id', $user->id)->pluck('id');
            $pending = VenueInquiry::whereIn('venue_id', $venueIds)->where('status', 'pending')->count();
            $total = VenueInquiry::whereIn('venue_id', $venueIds)->count();
        } else {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true, 'data' => ['total' => $total, 'pending' => $pending]]);
    }
}