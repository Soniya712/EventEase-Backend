<?php

namespace App\Http\Controllers\Api;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class KhaltiPaymentController extends Controller
{
    // Initiate 30% advance payment
    public function initiate(Request $request)
    {
        try {
            Log::info('Khalti initiate started', $request->all());

            $validator = validator($request->all(), [
                'booking_id' => 'required|integer|exists:bookings,id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = $request->user();
            if (!$user) {
                return response()->json(['success' => false, 'error' => 'Unauthenticated'], 401);
            }

            $booking = Booking::where('user_id', $user->id)->find($request->booking_id);
            if (!$booking) {
                return response()->json(['success' => false, 'error' => 'Booking not found'], 404);
            }

            if ($booking->payment_status === 'paid') {
                return response()->json(['success' => false, 'error' => 'Already paid'], 400);
            }

            if ($booking->status !== 'confirmed') {
                return response()->json(['success' => false, 'error' => 'Booking not confirmed'], 400);
            }

            $secretKey = env('KHALTI_SECRET_KEY');
            if (!$secretKey) {
                return response()->json(['success' => false, 'error' => 'Payment gateway not configured'], 500);
            }

            $amountInPaisa = (int) ($booking->total_amount * 100 * 30 / 100);

            $khaltiResponse = Http::withHeaders([
                'Authorization' => 'Key ' . $secretKey,
            ])->withOptions(['verify' => false])
                ->post('https://dev.khalti.com/api/v2/epayment/initiate/', [
                    'return_url' => env('APP_URL') . '/api/khalti-payment/verify',
                    'website_url' => env('FRONTEND_URL'),
                    'amount' => $amountInPaisa,
                    'purchase_order_id' => (string) $booking->id,
                    'purchase_order_name' => "Booking #{$booking->id}",
                ]);

            if (!$khaltiResponse->successful()) {
                Log::error('Khalti API error', [
                    'status' => $khaltiResponse->status(),
                    'body' => $khaltiResponse->body()
                ]);
                return response()->json(['success' => false, 'error' => 'Failed to initiate payment with Khalti'], 500);
            }

            $data = $khaltiResponse->json();
            if (!isset($data['payment_url'])) {
                return response()->json(['success' => false, 'error' => 'Invalid response from payment gateway'], 500);
            }

            return response()->json(['success' => true, 'payment_url' => $data['payment_url']]);
        } catch (\Exception $e) {
            Log::error('Khalti initiate exception', ['message' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
        }
    }

    // Verify 30% advance payment
    public function verify(Request $request)
{
    try {
        $pidx = $request->query('pidx');
        $bookingId = $request->query('purchase_order_id');
        $status = $request->query('status');

        Log::info('Khalti callback', ['pidx' => $pidx, 'booking_id' => $bookingId, 'status' => $status]);

        if ($status !== 'Completed' || !$bookingId) {
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
        }

        $booking = Booking::find($bookingId);
        if (!$booking) {
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
        }

        // Already fully paid? prevent duplicate
        if ($booking->payment_status === 'paid') {
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=success');
        }

        // Calculate 30% advance
        $advancePercent = 30;
        $advancePaid = ($booking->total_amount * $advancePercent) / 100;
        $remainingDue = $booking->total_amount - $advancePaid;

        $booking->advance_paid = $advancePaid;
        $booking->remaining_due = $remainingDue;
        $booking->advance_paid_at = now();
        $booking->payment_status = ($remainingDue > 0) ? 'partial' : 'paid';
        $booking->save();

        // ✅ FIXED: Send notification to both customer and owner
        NotificationHelper::advancePaymentReceived(
            $booking->user_id,           // customer ID
            $booking->venue->owner_id,   // owner ID (from venue)
            $booking->id,                // booking ID
            $advancePaid,                // amount (calculated)
            $booking->venue->name        // venue name
        );

        return redirect(env('FRONTEND_URL') . '/my-bookings?payment=success');
    } catch (\Exception $e) {
        Log::error('Verify exception', ['message' => $e->getMessage()]);
        return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
    }
}

    // Initiate full payment (remaining due)
    public function initiateFullPayment(Request $request)
    {
        $request->validate(['booking_id' => 'required|exists:bookings,id']);

        $user = $request->user();
        $booking = Booking::where('user_id', $user->id)->findOrFail($request->booking_id);

        if ($booking->payment_status === 'paid') {
            return response()->json(['error' => 'Already fully paid'], 400);
        }

        $amountInPaisa = (int) ($booking->remaining_due * 100);
        $secretKey = env('KHALTI_SECRET_KEY');

        $response = Http::withHeaders(['Authorization' => 'Key ' . $secretKey])
            ->withOptions(['verify' => false])
            ->post('https://dev.khalti.com/api/v2/epayment/initiate/', [
                'return_url' => env('APP_URL') . '/api/khalti-payment/verify-full',
                'website_url' => env('FRONTEND_URL'),
                'amount' => $amountInPaisa,
                'purchase_order_id' => (string) $booking->id,
                'purchase_order_name' => "Full Payment for Booking #{$booking->id}",
            ]);

        if ($response->failed()) {
            return response()->json(['error' => 'Failed to initiate full payment'], 500);
        }

        return response()->json(['payment_url' => $response->json('payment_url')]);
    }

    // Verify full payment
    public function verifyFullPayment(Request $request)
    {
        $pidx = $request->query('pidx');
        $bookingId = $request->query('purchase_order_id');
        $status = $request->query('status');

        if ($status !== 'Completed' || !$bookingId) {
            return redirect(env('FRONTEND_URL') . '/my-bookings?payment=failed');
        }

        $booking = Booking::find($bookingId);
        if ($booking && $booking->payment_status !== 'paid') {
            $booking->advance_paid = $booking->total_amount; // full amount
            $booking->remaining_due = 0;
            $booking->payment_status = 'paid';

            if (!$booking->advance_paid_at) {
                $booking->advance_paid_at = now(); // ✅ save date if missing
            }

            $booking->save();
            NotificationHelper::remainingPaymentReceived(
                $booking->user_id,
                $booking->id,
                $request->amount,
                $booking->venue->name
            );

        }

        return redirect(env('FRONTEND_URL') . '/my-bookings?payment=success');
    }
}
