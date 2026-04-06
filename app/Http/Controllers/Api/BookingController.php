<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BookingController extends Controller
{
    /**
     * CUSTOMER: Store a new booking request.
     */
    public function store(Request $request)
    {
        $request->validate([
            'venue_id' => 'required|exists:venues,id',
            'event_date' => 'required|date|after:today',
            'guest_count' => 'required|integer|min:1',
            'event_type' => 'required|string',
        ]);
        // Get the venue by ID
        $venue = Venue::find($request->venue_id);

        // Calculate total price based on guest count
        // $totalPrice = $venue->price_per_plate * $request->guest_count;

        // Check if the venue is already booked/confirmed for that specific date
        $isBooked = Booking::where('venue_id', $request->venue_id)
            ->where('event_date', $request->event_date)
            ->where('status', 'confirmed')
            ->exists();


        if ($isBooked) {
            return response()->json(['message' => 'This venue is already booked for the selected date.'], 422);
        }

        $booking = Booking::create([
            'user_id' => Auth::id(),
            'venue_id' => $request->venue_id,
            'event_date' => $request->event_date,
            'guest_count' => $request->guest_count,
            'event_type' => $request->event_type,
            'special_requests' => $request->special_requests,
            'total_amount' => $request->total_amount,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Booking request sent successfully!',
            'booking' => $booking
        ], 201);
    }

    /**
     * CUSTOMER: Get bookings for the logged-in user.
     */
    public function userBookings()
    {
        $bookings = Booking::where('user_id', Auth::id())
            ->with('venue') // Load venue details (name, city, address, primary_image)
            ->latest()
            ->get()
            ->map(function ($booking) {
                // We map the data to match the Frontend Interface exactly
                return [
                    'id' => $booking->id,
                    'booking_id' => 'EVT-' . str_pad($booking->id, 5, '0', STR_PAD_LEFT), // Generates EVT-00001
                    'venue_id' => $booking->venue_id,
                    'venue_name' => $booking->venue->name,
                    'venue_image' => $booking->venue->primary_image,
                    'venue_city' => $booking->venue->city,
                    'venue_address' => $booking->venue->address,
                    'event_date' => $booking->event_date,
                    'event_time' => $booking->shift, // Mapping 'shift' (morning/day/evening) to event_time
                    'guest_count' => $booking->guest_count,
                    'total_amount' => (float)$booking->total_amount,
                    'status' => $booking->status,
                    'event_type' => $booking->event_type,
                    'contact_person' => Auth::user()->name,
                    'contact_phone' => Auth::user()->phone ?? 'N/A',
                    'contact_email' => Auth::user()->email,
                    'created_at' => $booking->created_at,
                    'payment_status' => $booking->status === 'confirmed' ? 'partial' : 'pending',
                    'confirmation_date' => $booking->confirmation_date,
                    'advance_payment_date' => $booking->advance_payment_date,
                    'advance_paid_at' => $booking->advance_paid_at,
                    'advance_paid' => $booking->advance_paid,
                    'remaining_due' => $booking->remaining_due,
                    'amenities_booked' => $booking->venue->amenities ?? [],
                ];
            });

        return response()->json($bookings);
    }

    /**
     * OWNER: Get all bookings for venues belonging to this owner.
     */
    public function ownerBookings()
    {
        // Fetches bookings where the related venue's user_id matches the logged-in owner
        $bookings = Booking::whereHas('venue', function ($query) {
            $query->where('user_id', Auth::id());
        })
            ->with(['venue', 'user']) // user is the customer who booked
            ->latest()
            ->get();

        return response()->json($bookings);
    }

    /**
     * OWNER: Approve or Reject a booking.
     */
    public function updateStatus(Request $request, $id)
    {
        // $request->validate([
        //     'status' => 'required|in:confirmed,cancelled,completed'
        // ]);

        // Find booking only if it belongs to a venue owned by the current user
        $booking = Booking::whereHas('venue', function ($query) {
            $query->where('user_id', Auth::id());
        })->findOrFail($id);

        $isConfirmed = $request->status === 'confirmed';
        $booking->update([
            'status' => $request->status,
            'confirmation_date' => $isConfirmed && !$booking->confirmation_date
                ? now()
                : $booking->confirmation_date,
            'advance_payment_date' => $isConfirmed && !$booking->advance_payment_date
                ? now()->addDays(7)
                : $booking->advance_payment_date,
        ]);


        return response()->json([
            'message' => 'Booking status updated to ' . $request->status,
            'booking' => $booking
        ]);
    }


    public function show($id)
    {
        $booking = Booking::where('user_id', auth()->id())->findOrFail($id);
        return response()->json($booking);
    }
}
