<?php

namespace App\Helpers;

use App\Models\Notification;

class NotificationHelper
{
    public static function send($userId, $type, $title, $message, $data = [])
    {
        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
        ]);
    }

    // New booking -> notify owner
    public static function newBookingToOwner($ownerId, $bookingId, $customerName, $venueName)
    {
        return self::send(
            $ownerId,
            'new_booking',
            'New Booking Request',
            "{$customerName} has requested a booking at {$venueName} (Booking #{$bookingId}).",
            ['booking_id' => $bookingId, 'type' => 'new_booking', 'venue_name' => $venueName]
        );
    }

    // Booking status changed -> notify customer
    public static function bookingStatusToCustomer($customerId, $bookingId, $status, $venueName)
    {
        $title = $status === 'confirmed' ? 'Booking Confirmed' : 'Booking ' . ucfirst($status);
        $message = $status === 'confirmed'
            ? "Your booking #{$bookingId} at {$venueName} has been confirmed. Please pay the advance within 7 days."
            : "Your booking #{$bookingId} at {$venueName} has been {$status}.";
        return self::send(
            $customerId,
            'booking_update',
            $title,
            $message,
            ['booking_id' => $bookingId, 'status' => $status, 'venue_name' => $venueName]
        );
    }

    // Advance payment received -> notify customer (and optionally owner)
   // Updated method in NotificationHelper
public static function advancePaymentReceived($customerId, $ownerId, $bookingId, $amount, $venueName)
{
    // 1. Notify customer
    self::send(
        $customerId,
        'payment_received',
        'Advance Payment Received',
        "Advance payment of ₹{$amount} for booking #{$bookingId} at {$venueName} has been received.",
        ['booking_id' => $bookingId, 'amount' => $amount, 'type' => 'advance']
    );

    // 2. Notify venue owner
    return self::send(
        $ownerId,
        'payment_received_owner',
        'Advance Payment Received from Customer',
        "Customer has paid advance ₹{$amount} for booking #{$bookingId} at {$venueName}.",
        ['booking_id' => $bookingId, 'amount' => $amount, 'type' => 'advance', 'customer_id' => $customerId]
    );
}

    // Remaining payment received -> notify customer
    public static function remainingPaymentReceived($customerId, $bookingId, $amount, $venueName)
    {
        return self::send(
            $customerId,
            'payment_received',
            'Final Payment Received',
            "Final payment of ₹{$amount} for booking #{$bookingId} at {$venueName} has been received.",
            ['booking_id' => $bookingId, 'amount' => $amount, 'type' => 'remaining']
        );
    }

    // Venue approved -> notify owner
    public static function venueApproved($ownerId, $venueName)
    {
        return self::send(
            $ownerId,
            'venue_approved',
            'Venue Approved',
            "Your venue '{$venueName}' has been approved and is now live.",
            ['venue_name' => $venueName]
        );
    }
}