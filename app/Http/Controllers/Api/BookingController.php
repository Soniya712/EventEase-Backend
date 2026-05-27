<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Venue;
use App\Helpers\NotificationHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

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

        $venue = Venue::find($request->venue_id);

        // Check if venue is already booked for that date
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

        // 🔔 Notify venue owner
        NotificationHelper::newBookingToOwner(
            $venue->user_id,
            $booking->id,
            Auth::user()->name,
            $venue->name
        );

        return response()->json([
            'message' => 'Booking request sent successfully!',
            'booking' => $booking
        ], 201);
    }

    /**
     * USER: Get payment history (consolidated from bookings)
     */
    public function paymentHistory()
    {
        $user = Auth::user();
        $bookings = Booking::where('user_id', $user->id)
            ->with('venue')
            ->latest()
            ->get();

        $payments = [];

        foreach ($bookings as $booking) {
            // Advance payment
            if ($booking->advance_paid > 0 && $booking->advance_paid_at) {
                $payments[] = [
                    'id'             => $booking->id . '-advance',
                    'booking_id'     => $booking->id,
                    'amount'         => (float) $booking->advance_paid,
                    'type'           => 'advance',
                    'status'         => 'paid',
                    'payment_method' => 'Khalti',
                    'transaction_id' => $booking->advance_transaction_id ?? 'N/A',
                    'paid_at'        => $booking->advance_paid_at,
                    'created_at'     => $booking->advance_paid_at,
                    'booking'        => [
                        'id'          => $booking->id,
                        'booking_id'  => $booking->booking_id ?? 'BK-' . $booking->id,
                        'venue_name'  => $booking->venue->name,
                        'event_date'  => $booking->event_date->toDateString(),
                        'venue_city'  => $booking->venue->city,
                    ],
                ];
            }

            // Final payment (if remaining_due == 0 and advance was less than total)
            if ($booking->remaining_due == 0 && $booking->advance_paid > 0 && $booking->advance_paid < $booking->total_amount) {
                $finalAmount = $booking->total_amount - $booking->advance_paid;
                $payments[] = [
                    'id'             => $booking->id . '-final',
                    'booking_id'     => $booking->id,
                    'amount'         => (float) $finalAmount,
                    'type'           => 'remaining',
                    'status'         => 'paid',
                    'payment_method' => 'Khalti',
                    'transaction_id' => 'FINAL-' . $booking->id,
                    'paid_at'        => $booking->updated_at->toISOString(),
                    'created_at'     => $booking->updated_at->toISOString(),
                    'booking'        => [
                        'id'          => $booking->id,
                        'booking_id'  => $booking->booking_id ?? 'BK-' . $booking->id,
                        'venue_name'  => $booking->venue->name,
                        'event_date'  => $booking->event_date->toDateString(),
                        'venue_city'  => $booking->venue->city,
                    ],
                ];
            }
        }

        usort($payments, fn($a, $b) => strtotime($b['paid_at']) - strtotime($a['paid_at']));
        return response()->json($payments);
    }

    /**
     * CUSTOMER: Get bookings for the logged-in user.
     */
    public function userBookings()
    {
        $bookings = Booking::where('user_id', Auth::id())
            ->with('venue')
            ->latest()
            ->get()
            ->map(function ($booking) {
                return [
                    'id' => $booking->id,
                    'booking_id' => 'EVT-' . str_pad($booking->id, 5, '0', STR_PAD_LEFT),
                    'venue_id' => $booking->venue_id,
                    'venue_name' => $booking->venue->name,
                    'venue_image' => $booking->venue->primary_image,
                    'venue_city' => $booking->venue->city,
                    'venue_address' => $booking->venue->address,
                    'event_date' => $booking->event_date,
                    'event_time' => $booking->shift,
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
        $bookings = Booking::whereHas('venue', function ($query) {
            $query->where('user_id', Auth::id());
        })->with(['venue', 'user'])->latest()->get();

        return response()->json($bookings);
    }

    /**
     * OWNER: Approve or Reject a booking.
     */
    public function updateStatus(Request $request, $id)
    {
        $booking = Booking::whereHas('venue', function ($query) {
            $query->where('user_id', Auth::id());
        })->findOrFail($id);

        $oldStatus = $booking->status;
        $newStatus = $request->status;
        $isConfirmed = $newStatus === 'confirmed';

        $booking->update([
            'status' => $newStatus,
            'confirmation_date' => $isConfirmed && !$booking->confirmation_date ? now() : $booking->confirmation_date,
            'advance_payment_date' => $isConfirmed && !$booking->advance_payment_date ? now()->addDays(7) : $booking->advance_payment_date,
        ]);

        // 🔔 Notify the customer about the status change
        NotificationHelper::bookingStatusToCustomer(
            $booking->user_id,
            $booking->id,
            $newStatus,
            $booking->venue->name
        );

        return response()->json([
            'message' => 'Booking status updated to ' . $newStatus,
            'booking' => $booking
        ]);
    }

    /**
     * CUSTOMER: Show a single booking.
     */
    public function show($id)
    {
        $booking = Booking::where('user_id', auth()->id())->findOrFail($id);
        return response()->json($booking);
    }

    /**
     * CUSTOMER: Get invoice data (for invoice page)
     */
    public function invoice($id)
    {
        $booking = Booking::with('venue')
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $payments = [];
        if ($booking->advance_paid > 0 && $booking->advance_paid_at) {
            $payments[] = [
                'id' => $booking->id . '-advance',
                'amount' => (float) $booking->advance_paid,
                'type' => 'advance',
                'status' => 'paid',
                'transaction_id' => $booking->advance_transaction_id ?? 'N/A',
                'paid_at' => $booking->advance_paid_at,
            ];
        }

        return response()->json([
            'id' => $booking->id,
            'booking_id' => $booking->booking_id ?? 'BK-' . $booking->id,
            'venue_id' => $booking->venue_id,
            'event_date' => $booking->event_date->toDateString(),
            'guest_count' => $booking->guest_count,
            'total_amount' => (float) $booking->total_amount,
            'advance_paid' => (float) $booking->advance_paid,
            'remaining_due' => (float) $booking->remaining_due,
            'status' => $booking->status,
            'payment_status' => $booking->payment_status,
            'created_at' => $booking->created_at->toISOString(),
            'venue' => [
                'id' => $booking->venue->id,
                'name' => $booking->venue->name,
                'city' => $booking->venue->city,
                'address' => $booking->venue->address,
                'price_per_plate' => (float) $booking->venue->price_per_plate,
                'hall_cost' => (float) $booking->venue->hall_cost,
                'primary_image' => $booking->venue->primary_image,
            ],
            'payments' => $payments,
        ]);
    }
    /**
 * OWNER: Get all payments for bookings of owner's venues
 */
public function ownerPayments()
{
    $user = Auth::user();
    
    // Get all venue IDs owned by this user
    $venueIds = Venue::where('user_id', $user->id)->pluck('id');
    
    // Get all bookings for those venues
    $bookings = Booking::whereIn('venue_id', $venueIds)
        ->with('venue')
        ->latest()
        ->get();
    
    $payments = [];
    
    foreach ($bookings as $booking) {
        // Advance payment
        if ($booking->advance_paid > 0 && $booking->advance_paid_at) {
            $payments[] = [
                'id'             => $booking->id . '-advance',
                'booking_id'     => $booking->id,
                'booking_reference' => 'EVT-' . str_pad($booking->id, 5, '0', STR_PAD_LEFT),
                'customer_name'  => $booking->user->name ?? 'Customer',
                'customer_email' => $booking->user->email ?? 'N/A',
                'customer_phone' => $booking->user->phone ?? 'N/A',
                'venue_name'     => $booking->venue->name,
                'event_date'     => $booking->event_date->toDateString(),
                'amount'         => (float) $booking->advance_paid,
                'type'           => 'advance',
                'status'         => 'paid',
                'payment_method' => 'Khalti',
                'transaction_id' => $booking->advance_transaction_id ?? 'N/A',
                'paid_at'        => $booking->advance_paid_at,
            ];
        }
        
        // Final payment (remaining due paid)
        if ($booking->remaining_due == 0 && $booking->advance_paid > 0 && $booking->advance_paid < $booking->total_amount) {
            $finalAmount = $booking->total_amount - $booking->advance_paid;
            $payments[] = [
                'id'             => $booking->id . '-final',
                'booking_id'     => $booking->id,
                'booking_reference' => 'EVT-' . str_pad($booking->id, 5, '0', STR_PAD_LEFT),
                'customer_name'  => $booking->user->name ?? 'Customer',
                'customer_email' => $booking->user->email ?? 'N/A',
                'customer_phone' => $booking->user->phone ?? 'N/A',
                'venue_name'     => $booking->venue->name,
                'event_date'     => $booking->event_date->toDateString(),
                'amount'         => (float) $finalAmount,
                'type'           => 'remaining',
                'status'         => 'paid',
                'payment_method' => 'Khalti',
                'transaction_id' => 'FINAL-' . $booking->id,
                'paid_at'        => $booking->updated_at->toISOString(),
            ];
        }
    }
    
    // Sort by paid_at descending (most recent first)
    usort($payments, fn($a, $b) => strtotime($b['paid_at']) - strtotime($a['paid_at']));
    
    return response()->json($payments);
}
}